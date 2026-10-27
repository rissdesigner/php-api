<?php

namespace App\Http\Resources;

use App\Services\SalesGoalService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesGoalPaymentUserResource extends JsonResource
{
    /**
     * Shaped like a seller of GET /sales-goals/summary, plus every metric in `detail`.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            ...app(SalesGoalService::class)->paymentSeller($this->resource),
            'detail' => SalesGoalPaymentMetricResource::collection($this->whenLoaded('metrics')),
        ];
    }
}
