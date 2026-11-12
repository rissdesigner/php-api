<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxResource extends JsonResource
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
            'name_spanish' => $this->name_spanish,
            'description' => $this->description,
            'type' => $this->type?->value,
            'rate' => $this->rate,
            'country_id' => $this->country_id,
        ];
    }
}
