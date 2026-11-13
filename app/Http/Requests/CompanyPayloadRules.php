<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\ContactBusiness;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait CompanyPayloadRules
{
    use ValidatesAddressPayload;

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! is_array($this->input('address'))) {
                return;
            }

            $this->validateStateMatchesCountry($validator, 'address.country_id', 'address.state_id');
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function companyFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';
        $company = $this->routeCompany();

        return array_merge([
            'slug' => [$presence, 'string', 'max:255', Rule::unique('companies', 'slug')->ignore($company)],
            'name' => [$presence, 'string', 'max:255'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:20', Rule::unique('companies', 'tax_id')->ignore($company)],
            'contact_business_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists(ContactBusiness::class, 'id')->whereNull('deleted_at'),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'bank_account' => ['sometimes', 'nullable', 'string', 'max:30'],
            'bank_clabe' => ['sometimes', 'nullable', 'digits:18'],
            'description' => ['sometimes', 'nullable', 'string'],
            'address' => ['sometimes', 'nullable', 'array'],
        ], $this->addressFieldRules('address', excludeIfParentNull: true));
    }

    protected function routeCompany(): ?Company
    {
        $company = $this->route('company');

        return $company instanceof Company ? $company : null;
    }
}
