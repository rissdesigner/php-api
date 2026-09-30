<?php

namespace App\Http\Requests;

use App\Models\Permission;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PermissionAssignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'permission_ids' => ['required', 'array', 'min:1'],
            'permission_ids.*' => ['integer', Rule::exists(Permission::class, 'id')],
            'user_ids' => ['present', 'array'],
            'user_ids.*' => ['integer', Rule::exists(User::class, 'id')],
            'profile_ids' => ['present', 'array'],
            'profile_ids.*' => ['integer', Rule::exists(Profile::class, 'id')],
            'mode' => ['required', 'string', Rule::in(['attach', 'replace'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $userIds = $this->input('user_ids', []);
            $profileIds = $this->input('profile_ids', []);

            if ($userIds === [] && $profileIds === []) {
                $validator->errors()->add(
                    'user_ids',
                    __('At least one user or profile is required.')
                );
            }
        });
    }
}
