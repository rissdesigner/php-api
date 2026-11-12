<?php

namespace App\Http\Requests;

use App\Models\Country;
use App\Models\Currency;
use Illuminate\Validation\Rule;

trait CountryPayloadRules
{
    /**
     * @return array<string, mixed>
     */
    protected function countryFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'slug' => array_merge(
                $creating ? ['required'] : ['sometimes'],
                ['string', 'max:2', Rule::unique('countries', 'slug')->ignore($this->routeCountry())]
            ),
            'name' => [$presence, 'string', 'max:255'],
            'calling_code' => [$presence, 'string', 'max:5'],
            'currency_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Currency::class, 'id')],
        ];
    }

    protected function routeCountry(): ?Country
    {
        $country = $this->route('country');

        return $country instanceof Country ? $country : null;
    }
}
