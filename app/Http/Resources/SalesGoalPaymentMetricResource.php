<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesGoalPaymentMetricResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'metric' => $this->metric->value,
            'name' => $this->metric->label(),
            'unit' => $this->metric->unit(),
            'target' => $this->target,
            'weight' => $this->weight,
            'records' => $this->records,
            'actual' => $this->actual,
            'progress' => $this->progress,
            'capped_progress' => $this->capped_progress,
            'contribution' => $this->contribution,
        ];
    }
}
