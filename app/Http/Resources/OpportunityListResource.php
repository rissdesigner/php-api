<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\IncludesLockFlags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OpportunityListResource extends JsonResource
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
            'name' => $this->name,
            'amount' => $this->amount,
            'score' => $this->score,
            'contact_id' => $this->contact_id,
            'contact_name' => $this->whenLoaded('contact', fn () => $this->contact?->name),
            'user_id' => $this->user_id,
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'user_login' => $this->whenLoaded('user', fn () => $this->user?->login),
            'status_id' => $this->status_id,
            'currency_id' => $this->currency_id,
            'expected_close_date' => $this->expected_close_date,
            'closed_at' => $this->closed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'sale' => new SaleRelatedResource($this->whenLoaded('sale')),
            'status' => new StatusResource($this->whenLoaded('status')),
            ...$this->lockFlags(),
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
        ];
    }
}
