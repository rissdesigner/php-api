<?php

namespace App\Http\Requests;

use App\Models\Permission;
use App\Models\Profile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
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
        $profileId = $this->routeProfile()?->id;

        return [
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('profiles', 'slug')->ignore($profileId)],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', Rule::exists(Permission::class, 'id')],
        ];
    }

    private function routeProfile(): ?Profile
    {
        $profile = $this->route('profile');

        return $profile instanceof Profile ? $profile : null;
    }
}
