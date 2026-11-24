<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\IncludesLockFlags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuoteListResource extends JsonResource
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
            'contact_name' => $this->whenLoaded('contact', fn () => $this->contact?->name),
            'parent_quote_id' => $this->parent_quote_id,
            'parent_quote_slug' => $this->whenLoaded('parentQuote', fn () => $this->parentQuote?->slug),
            'expiration_date' => $this->expiration_date,
            'status_id' => $this->status_id,
            'currency_id' => $this->currency_id,
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'tax' => $this->tax,
            'total' => $this->total,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'sale' => new SaleRelatedResource($this->whenLoaded('sale')),
            'status' => new StatusResource($this->whenLoaded('status')),
            ...$this->lockFlags(),
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
            'created_by_user' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy?->id,
                'name' => $this->createdBy?->name,
                'login' => $this->createdBy?->login,
            ]),
        ];
    }
}
