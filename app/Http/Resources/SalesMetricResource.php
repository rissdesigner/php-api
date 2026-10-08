<?php

namespace App\Http\Resources;

use App\Enums\SalesMetric;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SalesMetric $resource
 */
class SalesMetricResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource->definition();
    }
}
