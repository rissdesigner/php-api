<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'contact_id' => $this->contact_id,
            'contact_name' => $this->whenLoaded('contact', fn () => $this->contact?->name),
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'opportunity' => $this->when(
                $this->relationLoaded('opportunity'),
                fn () => $this->opportunity
                    ? new OpportunityListResource($this->opportunity)
                    : null
            ),
            'quotes' => QuoteListResource::collection($this->whenLoaded('quotes')),
            'invoices' => InvoiceListResource::collection($this->whenLoaded('invoices')),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
        ];
    }
}
