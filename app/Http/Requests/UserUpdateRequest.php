<?php

namespace App\Http\Requests;

use App\Enums\Language;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UserUpdateRequest extends FormRequest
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
        $userId = $this->routeUser()?->id;

        return array_merge([
            'name' => ['sometimes', 'string', 'max:255'],
            'login' => ['sometimes', 'string', 'max:20', Rule::unique('users', 'login')->ignore($userId)],
            'role' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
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

    private function routeUser(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }
}
