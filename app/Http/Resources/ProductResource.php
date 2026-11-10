<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type?->value,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'currency_id' => $this->currency_id,
            'price_unit' => $this->price_unit,
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
            'taxes' => TaxResource::collection($this->whenLoaded('taxes')),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
        ];
    }
}
