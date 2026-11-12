<?php

namespace App\Http\Requests;

use App\Models\Country;
use App\Models\State;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait StatePayloadRules
{
    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $validator) => $this->validateSlugIsUniqueInCountry($validator));
    }

    /**
     * @return array<string, mixed>
     */
    protected function stateFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'slug' => [$presence, 'string', 'max:10'],
            'name' => [$presence, 'string', 'max:255'],
            'country_id' => [
                $presence,
                'integer',
                Rule::exists(Country::class, 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    protected function routeState(): ?State
    {
        $state = $this->route('state');

        return $state instanceof State ? $state : null;
    }

    /**
     * State codes only repeat across countries (e.g. "AL" in the US and Brazil). Moving a state to
     * another country must also check its current slug there.
     */
    protected function validateSlugIsUniqueInCountry(Validator $validator): void
    {
        $state = $this->routeState();

        if ($validator->errors()->hasAny(['slug', 'country_id']) || ($state && ! $this->hasAny(['slug', 'country_id']))) {
            return;
        }

        $taken = State::withTrashed()
            ->where('country_id', $this->input('country_id', $state?->country_id))
            ->where('slug', $this->input('slug', $state?->slug))
            ->when($state, fn ($query) => $query->whereKeyNot($state->getKey()))
            ->exists();

        if ($taken) {
            $validator->errors()->add('slug', __('validation.unique', ['attribute' => 'slug']));
        }
    }
}
