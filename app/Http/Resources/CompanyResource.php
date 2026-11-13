<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'legal_name' => $this->legal_name,
            'tax_id' => $this->tax_id,
            'contact_business_id' => $this->contact_business_id,
            'phone' => $this->phone,
            'email' => $this->email,
            'contact_name' => $this->contact_name,
            'image' => $this->image,
            'bank_name' => $this->bank_name,
            'bank_account' => $this->bank_account,
            'bank_clabe' => $this->bank_clabe,
            'address_id' => $this->address_id,
            'description' => $this->description,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'contact_business' => $this->whenLoaded('contactBusiness', fn () => $this->contactBusiness ? [
                'id' => $this->contactBusiness->id,
                'slug' => $this->contactBusiness->slug,
                'name' => $this->contactBusiness->name,
            ] : null),
            'address' => $this->whenLoaded('address', fn () => $this->address ? new AddressResource($this->address) : null),
        ];
    }
}
