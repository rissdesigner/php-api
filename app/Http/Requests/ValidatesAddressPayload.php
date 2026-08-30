<?php

namespace App\Http\Requests;

use App\Enums\AddressType;
use App\Models\State;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesAddressPayload
{
    /**
     * @return array<string, mixed>
     */
    protected function addressFieldRules(string $prefix, bool $excludeIfParentNull = false): array
    {
        $exclude = $excludeIfParentNull
            ? [Rule::excludeIf(fn (): bool => ! is_array($this->input('address')))]
            : [];

        return [
            "{$prefix}.id" => [...$exclude, 'sometimes', 'integer', Rule::exists('addresses', 'id')->whereNull('deleted_at')],
            "{$prefix}.type" => [...$exclude, 'required', Rule::enum(AddressType::class)],
            "{$prefix}.line_1" => [...$exclude, 'required', 'string', 'max:255'],
            "{$prefix}.line_2" => [...$exclude, 'sometimes', 'nullable', 'string', 'max:255'],
            "{$prefix}.neighborhood" => [...$exclude, 'sometimes', 'nullable', 'string', 'max:255'],
            "{$prefix}.city" => [...$exclude, 'required', 'string', 'max:255'],
            "{$prefix}.municipality" => [...$exclude, 'sometimes', 'nullable', 'string', 'max:255'],
            "{$prefix}.zip_code" => [...$exclude, 'required', 'string', 'max:20'],
            "{$prefix}.country_id" => [...$exclude, 'required', 'integer', Rule::exists('countries', 'id')->whereNull('deleted_at')],
            "{$prefix}.state_id" => [...$exclude, 'required', 'integer', Rule::exists('states', 'id')->whereNull('deleted_at')],
            "{$prefix}.main" => [...$exclude, 'sometimes', 'boolean'],
        ];
    }

    protected function validateStateMatchesCountry(Validator $validator, string $countryKey, string $stateKey): void
    {
        $countryId = data_get($validator->getData(), $countryKey);
        $stateId = data_get($validator->getData(), $stateKey);

        if (! $countryId || ! $stateId) {
            return;
        }

        $matches = State::query()
            ->whereKey($stateId)
            ->where('country_id', $countryId)
            ->exists();

        if (! $matches) {
            $validator->errors()->add($stateKey, __('validation.exists', ['attribute' => $stateKey]));
        }
    }

    protected function validateAddressListStates(Validator $validator, string $listKey = 'addresses'): void
    {
        $addresses = data_get($validator->getData(), $listKey, []);

        if (! is_array($addresses)) {
            return;
        }

        foreach (array_keys($addresses) as $index) {
            $this->validateStateMatchesCountry(
                $validator,
                "{$listKey}.{$index}.country_id",
                "{$listKey}.{$index}.state_id"
            );
        }
    }
}
