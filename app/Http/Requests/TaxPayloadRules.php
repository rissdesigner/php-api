<?php

namespace App\Http\Requests;

use App\Enums\TaxType;
use App\Models\Country;
use App\Models\Tax;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait TaxPayloadRules
{
    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $validator): mixed => $this->validateTaxRateForType($validator));
    }

    /**
     * @return array<string, mixed>
     */
    protected function taxFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'slug' => array_merge(
                $creating ? ['required'] : ['sometimes'],
                ['string', 'max:100', Rule::unique('taxes', 'slug')->ignore($this->routeTax())]
            ),
            'name' => [$presence, 'string', 'max:100'],
            'name_spanish' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'type' => [$presence, Rule::enum(TaxType::class)],
            'rate' => [$presence, 'numeric', 'min:0', 'decimal:0,4', 'max:9999.9999'],
            'country_id' => [
                $presence,
                'integer',
                Rule::exists(Country::class, 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    protected function routeTax(): ?Tax
    {
        $tax = $this->route('tax');

        return $tax instanceof Tax ? $tax : null;
    }

    protected function validateTaxRateForType(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $type = TaxType::tryFrom((string) $this->resolvedTaxTypeValue());

        if ($type === null) {
            return;
        }

        $rate = $this->resolvedTaxRateValue();

        if ($rate === null) {
            return;
        }

        if ($type === TaxType::Percentage && (float) $rate > 100) {
            $validator->errors()->add(
                'rate',
                __('The rate must not be greater than 100 for percentage taxes.')
            );
        }
    }

    private function resolvedTaxTypeValue(): ?string
    {
        $type = $this->input('type');

        if ($type !== null) {
            return (string) $type;
        }

        $tax = $this->routeTax();

        return $tax?->type?->value;
    }

    private function resolvedTaxRateValue(): mixed
    {
        if ($this->has('rate')) {
            return $this->input('rate');
        }

        return $this->routeTax()?->rate;
    }
}
