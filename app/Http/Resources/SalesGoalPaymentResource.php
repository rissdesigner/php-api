<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesGoalPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'period' => $this->period?->format('Y-m'),
            'users_count' => $this->users_count,
            'bonus_amount' => $this->bonus_amount,
            'commission_amount' => $this->commission_amount,
            'total_amount' => $this->total_amount,
            'users' => SalesGoalPaymentUserResource::collection($this->whenLoaded('users')),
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
