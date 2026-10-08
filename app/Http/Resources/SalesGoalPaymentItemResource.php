<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesGoalPaymentItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'metric' => $this->metric->value,
            'item_id' => $this->item_id,
            'record' => $this->whenLoaded('record', fn () => $this->record === null ? null : [
                'id' => $this->record->id,
                'slug' => $this->record->slug,
                'name' => $this->record->name,
            ]),
            'amount' => $this->amount,
            'commission_amount' => $this->commission_amount,
        ];
    }
}
