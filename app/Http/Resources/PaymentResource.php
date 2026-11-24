<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\IncludesLockFlags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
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
            'contact_id' => $this->contact_id,
            'contact_name' => $this->whenLoaded('contact', fn () => $this->contact?->name),
            'sale_id' => $this->sale_id,
            'sale_slug' => $this->whenLoaded('sale', fn () => $this->sale?->slug),
            'invoice_id' => $this->invoice_id,
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice === null ? null : [
                'id' => $this->invoice->id,
                'slug' => $this->invoice->slug,
                'total' => $this->invoice->total,
                'balance' => $this->invoice->balance(),
                'currency' => new CurrencyResource($this->invoice->currency),
            ]),
            'status_id' => $this->status_id,
            'status' => new StatusResource($this->whenLoaded('status')),
            ...$this->lockFlags(),
            'payment_date' => $this->payment_date?->toDateString(),
            'amount' => $this->amount,
            'currency_id' => $this->currency_id,
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
            'exchange_rate' => $this->exchange_rate,
            'payment_method_id' => $this->payment_method_id,
            'payment_method' => new PaymentMethodResource($this->whenLoaded('paymentMethod')),
            'reference' => $this->reference,
            'notes' => $this->notes,
            'created_by' => $this->created_by,
            'created_by_user' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy?->id,
                'name' => $this->createdBy?->name,
                'login' => $this->createdBy?->login,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
