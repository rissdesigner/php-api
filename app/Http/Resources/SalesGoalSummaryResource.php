<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps the array built by SalesGoalService::summary().
 */
class SalesGoalSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'period' => $this->resource['period'],
            'sellers' => $this->resource['sellers'],
            'totals' => $this->resource['totals'],
        ];
    }
}
