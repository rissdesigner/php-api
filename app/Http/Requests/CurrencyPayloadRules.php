<?php

namespace App\Http\Requests;

use App\Models\Currency;
use Illuminate\Validation\Rule;

trait CurrencyPayloadRules
{
    /**
     * @return array<string, mixed>
     */
    protected function currencyFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'slug' => array_merge(
                $creating ? ['required'] : ['sometimes'],
                ['string', 'max:10', Rule::unique('currencies', 'slug')->ignore($this->routeCurrency())]
            ),
            'name' => [$presence, 'string', 'max:100'],
            'rate' => [$presence, 'numeric', 'gt:0', 'decimal:0,6', 'max:99999999.999999'],
        ];
    }

    protected function routeCurrency(): ?Currency
    {
        $currency = $this->route('currency');

        return $currency instanceof Currency ? $currency : null;
    }
}
