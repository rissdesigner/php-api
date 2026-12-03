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
            'email_signature' => $this->email_signature,
            'language' => $this->language?->value,
            'image_profile' => $this->image_profile,
            'permissions' => $this->effectivePermissionSlugs(),
            'company' => $this->companyDetail(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function companyDetail(): ?array
    {
        $company = $this->company;

        if (! $company) {
            return null;
        }

        return [
            'slug' => $company->slug,
            'name' => $company->name,
            'legal_name' => $company->legal_name,
            'tax_id' => $company->tax_id,
            'phone' => $company->phone,
            'email' => $company->email,
            'contact_name' => $company->contact_name,
            'image' => $company->image,
        ];
    }
}
