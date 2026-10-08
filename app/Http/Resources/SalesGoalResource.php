<?php

namespace App\Http\Resources;

use App\Models\SalesGoalMetric;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesGoalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
                'login' => $this->user?->login,
            ]),
            'period' => $this->period?->format('Y-m'),
            'effective_to' => $this->effective_to?->format('Y-m'),
            // Grouping key for lists: start and end month, the end is empty while open-ended.
            'validity' => $this->period?->format('Y-m').'/'.($this->effective_to?->format('Y-m') ?? ''),
            'bonus_amount' => $this->bonus_amount,
            'threshold_percent' => $this->threshold_percent,
            'commission_percent' => $this->commission_percent,
            'metrics' => $this->whenLoaded('metrics', fn () => $this->metrics->map(fn (SalesGoalMetric $metric): array => [
                'metric' => $metric->metric->value,
                'target' => $metric->target,
                'weight' => $metric->weight,
            ])->values()),
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
