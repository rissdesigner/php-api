<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\IncludesLockFlags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuoteDetailResource extends JsonResource
{
    use IncludesLockFlags;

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
            'parent_quote_id' => $this->parent_quote_id,
            'expiration_date' => $this->expiration_date,
            'status_id' => $this->status_id,
            'currency_id' => $this->currency_id,
            'exchange_rate' => $this->exchange_rate,
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'tax' => $this->tax,
            'total' => $this->total,
            'notes' => $this->notes,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'sale' => new SaleRelatedResource($this->whenLoaded('sale')),
            'opportunity' => $this->when(
                $this->relationLoaded('sale'),
                fn () => $this->sale?->opportunity
                    ? new OpportunityListResource($this->sale->opportunity)
                    : null
            ),
            'contact' => new ContactRelatedResource($this->whenLoaded('contact')),
            'status' => new StatusResource($this->whenLoaded('status')),
            ...$this->lockFlags(),
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
            'parent_quote' => new QuoteListResource($this->whenLoaded('parentQuote')),
            'items' => QuoteItemResource::collection($this->whenLoaded('items')),
            'invoices' => $this->whenLoaded('invoices', fn () => $this->invoices->map(fn ($invoice) => [
                'id' => $invoice->id,
                'slug' => $invoice->slug,
            ])->values()),
            'created_by_user' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy?->id,
                'name' => $this->createdBy?->name,
                'login' => $this->createdBy?->login,
            ]),
        ];
    }
}
