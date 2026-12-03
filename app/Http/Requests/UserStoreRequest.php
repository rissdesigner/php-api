<?php

namespace App\Http\Requests;

use App\Enums\Language;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Profile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UserStoreRequest extends FormRequest
{
    use NormalizesUserIdentifiers, ValidatesAddressPayload;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'name' => ['required', 'string', 'max:255'],
            'login' => ['required', 'string', 'max:20', 'unique:users,login'],
            'role' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'email_signature' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'light_mode' => ['sometimes', 'boolean'],
            'language' => ['sometimes', Rule::enum(Language::class)],
            'company_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Company::class, 'id')->whereNull('deleted_at')],
            'profile_ids' => ['sometimes', 'array'],
            'profile_ids.*' => ['integer', Rule::exists(Profile::class, 'id')],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', Rule::exists(Permission::class, 'id')],
            'address' => ['sometimes', 'nullable', 'array'],
        ], $this->addressFieldRules('address', excludeIfParentNull: true));
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('address') === null) {
                return;
            }

            $this->validateStateMatchesCountry($validator, 'address.country_id', 'address.state_id');
        });
    }
}
