<?php

namespace App\Http\Requests;

use App\Models\ContactBusiness;
use App\Models\Country;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ContactBusinessPayloadRules
{
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateSlugIsUniqueInCountry($validator);
            $this->validateCountryAndTypeAreLockedWhileInUse($validator);
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function contactBusinessFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'slug' => [$presence, 'string', 'max:255'],
            'name' => [$presence, 'string', 'max:255'],
            'country_id' => [
                $presence,
                'integer',
                Rule::exists(Country::class, 'id')->whereNull('deleted_at'),
            ],
            'type' => [$presence, Rule::in(['company', 'person'])],
        ];
    }

    protected function routeContactBusiness(): ?ContactBusiness
    {
        $contactBusiness = $this->route('contactBusiness');

        return $contactBusiness instanceof ContactBusiness ? $contactBusiness : null;
    }

    protected function validateSlugIsUniqueInCountry(Validator $validator): void
    {
        $business = $this->routeContactBusiness();

        if ($validator->errors()->hasAny(['slug', 'country_id']) || ($business && ! $this->hasAny(['slug', 'country_id']))) {
            return;
        }

        $taken = ContactBusiness::withTrashed()
            ->where('country_id', $this->input('country_id', $business?->country_id))
            ->where('slug', $this->input('slug', $business?->slug))
            ->when($business, fn ($query) => $query->whereKeyNot($business->getKey()))
            ->exists();

        if ($taken) {
            $validator->errors()->add('slug', __('validation.unique', ['attribute' => 'slug']));
        }
    }

    /**
     * A contact must keep the country and type of its business, so neither can change under existing contacts.
     */
    protected function validateCountryAndTypeAreLockedWhileInUse(Validator $validator): void
    {
        $business = $this->routeContactBusiness();

        if ($business === null) {
            return;
        }

        $changed = array_filter(
            ['country_id', 'type'],
            fn (string $field): bool => $this->has($field)
                && ! $validator->errors()->has($field)
                && (string) $this->input($field) !== (string) $business->getAttribute($field)
        );

        if ($changed === [] || ! $business->contacts()->withTrashed()->exists()) {
            return;
        }

        foreach ($changed as $field) {
            $validator->errors()->add(
                $field,
                __('The country and type of a business type cannot change while it has contacts.')
            );
        }
    }
}
