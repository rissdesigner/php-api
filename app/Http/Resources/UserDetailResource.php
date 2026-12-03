<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserDetailResource extends JsonResource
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
            'email_verified_at' => $this->email_verified_at,
            'last_login' => $this->last_login,
            'address_id' => $this->address_id,
            'company_id' => $this->company_id,
            'light_mode' => $this->light_mode,
            'notes' => $this->notes,
            'email_signature' => $this->email_signature,
            'language' => $this->language?->value,
            'image_profile' => $this->image_profile,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'address' => $this->address
                ? AddressResource::collection(collect([$this->address]))
                : [],
            'company' => $this->whenLoaded('company', fn () => $this->company ? [
                'id' => $this->company->id,
                'slug' => $this->company->slug,
                'name' => $this->company->name,
            ] : null),
            'profiles' => ProfileResource::collection($this->whenLoaded('profiles')),
            'permissions' => PermissionResource::collection($this->whenLoaded('permissions')),
        ];
    }
}
