<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserListResource extends JsonResource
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
            'company_name' => $this->company?->name,
            'light_mode' => $this->light_mode,
            'language' => $this->language?->value,
            'image_profile' => $this->image_profile,
            'address_name' => $this->addressName(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    private function addressName(): ?string
    {
        $address = $this->address;

        if (! $address) {
            return null;
        }

        return collect([
            $address->country?->name,
            $address->state?->name,
            $address->city,
            $address->line_1,
        ])->filter()->implode(', ');
    }
}
