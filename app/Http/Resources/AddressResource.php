<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AddressResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'line_1' => $this->line_1,
            'line_2' => $this->line_2,
            'neighborhood' => $this->neighborhood,
            'city' => $this->city,
            'municipality' => $this->municipality,
            'zip_code' => $this->zip_code,
            'country_id' => $this->country_id,
            'state_id' => $this->state_id,
            'main' => (bool) ($this->pivot?->main ?? false),
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'country' => $this->whenLoaded('country', fn () => [
                'id' => $this->country->id,
                'name' => $this->country->name,
                'slug' => $this->country->slug,
                'calling_code' => $this->country->calling_code,
            ]),
            'state' => $this->whenLoaded('state', fn () => [
                'id' => $this->state->id,
                'name' => $this->state->name,
                'slug' => $this->state->slug,
                'country_id' => $this->state->country_id,
            ]),
        ];
    }
}
