<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContactPhoneResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'country_id' => $this->country_id,
            'phone' => $this->phone,
            'type' => $this->type,
            'main' => (bool) $this->main,
            'description' => $this->description,
            'contact_id' => $this->contact_id,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'country' => $this->whenLoaded('country', fn () => [
                'id' => $this->country->id,
                'name' => $this->country->name,
                'slug' => $this->country->slug,
                'calling_code' => $this->country->calling_code,
            ]),
        ];
    }
}
