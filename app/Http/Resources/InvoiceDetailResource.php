<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\IncludesLockFlags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceDetailResource extends JsonResource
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
            'quote_id' => $this->quote_id,
            'invoice_date' => $this->invoice_date,
            'due_date' => $this->due_date,
            'status_id' => $this->status_id,
            'currency_id' => $this->currency_id,
            'exchange_rate' => $this->exchange_rate,
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'tax' => $this->tax,
            'total' => $this->total,
            'paid_amount' => $this->paidAmount(),
            'balance' => $this->balance(),
            'notes' => $this->notes,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'sale' => $this->whenLoaded('sale', fn () => $this->sale === null ? null : [
                'id' => $this->sale->id,
                'slug' => $this->sale->slug,
                'user' => $this->sale->relationLoaded('user')
                    ? $this->sale->user?->only(['id', 'name', 'login'])
                    : null,
                'opportunity' => $this->sale->relationLoaded('opportunity')
                    ? $this->sale->opportunity?->only(['id', 'slug'])
                    : null,
            ]),
            'contact' => new ContactRelatedResource($this->whenLoaded('contact')),
            'status' => new StatusResource($this->whenLoaded('status')),
            ...$this->lockFlags(),
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
            'quote' => new QuoteListResource($this->whenLoaded('quote')),
            'items' => InvoiceItemResource::collection($this->whenLoaded('items')),
            'attachments' => InvoiceAttachmentResource::collection($this->whenLoaded('attachments')),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'created_by_user' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy?->id,
                'name' => $this->createdBy?->name,
                'login' => $this->createdBy?->login,
            ]),
        ];
    }
}
