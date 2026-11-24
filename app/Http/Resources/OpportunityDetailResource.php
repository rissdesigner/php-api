<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\IncludesLockFlags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OpportunityDetailResource extends JsonResource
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
            'description' => $this->description,
            'notes' => $this->notes,
            'amount' => $this->amount,
            'score' => $this->score,
            'contact_id' => $this->contact_id,
            'user_id' => $this->user_id,
            'status_id' => $this->status_id,
            'currency_id' => $this->currency_id,
            'lost_reason_id' => $this->lost_reason_id,
            'expected_close_date' => $this->expected_close_date,
            'closed_at' => $this->closed_at,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'sale' => new SaleRelatedResource($this->whenLoaded('sale')),
            'contact' => new ContactRelatedResource($this->whenLoaded('contact')),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
                'login' => $this->user?->login,
            ]),
            'status' => new StatusResource($this->whenLoaded('status')),
            ...$this->lockFlags(),
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
            'lost_reason' => new LostReasonResource($this->whenLoaded('lostReason')),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'created_by_user' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy?->id,
                'name' => $this->createdBy?->name,
                'login' => $this->createdBy?->login,
            ]),
        ];
    }
}
