<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'sale_id' => $this->sale_id,
            'sale_slug' => $this->whenLoaded('sale', fn () => $this->sale?->slug),
            'contact_id' => $this->contact_id,
            'contact_name' => $this->whenLoaded('contact', fn () => $this->contact?->name),
            'quote_id' => $this->quote_id,
            'invoice_date' => $this->invoice_date,
            'due_date' => $this->due_date,
            'status_id' => $this->status_id,
            'currency_id' => $this->currency_id,
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'discount_type' => $this->discount_type?->value,
            'tax' => $this->tax,
            'total' => $this->total,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'sale' => new SaleRelatedResource($this->whenLoaded('sale')),
            'status' => new StatusResource($this->whenLoaded('status')),
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
        ];
    }
}
