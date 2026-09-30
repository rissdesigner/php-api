<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentItemTaxResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tax_id' => $this->tax_id,
            'base_amount' => $this->base_amount,
            'rate' => $this->rate,
            'tax_amount' => $this->tax_amount,
            'tax' => new TaxResource($this->whenLoaded('tax')),
        ];
    }
}
