<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'login' => $this->login,
            'role' => $this->role,
            'job_title' => $this->job_title,
            'email' => $this->email,
            'last_login' => $this->last_login,
            'light_mode' => $this->light_mode,
            'notes' => $this->notes,
            'language' => $this->language?->value,
            'image_profile' => $this->image_profile,
            'permissions' => $this->effectivePermissionSlugs(),
        ];
    }
}
