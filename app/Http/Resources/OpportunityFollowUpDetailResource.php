<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Expanded row of the opportunity follow-up report: every quote, payment and event of the opportunity.
 */
class OpportunityFollowUpDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'quotes' => QuoteListResource::collection($this->resource['quotes']),
            'payments' => PaymentResource::collection($this->resource['payments']),
            'events' => EventListResource::collection($this->resource['events']),
        ];
    }
}
