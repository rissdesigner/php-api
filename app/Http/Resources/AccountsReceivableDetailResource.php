<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Expanded row of the accounts receivable report: the pending invoices of the customer and the quotes,
 * opportunities and events of their sales.
 */
class AccountsReceivableDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'invoices' => SalesReportInvoiceResource::collection($this->resource['invoices']),
            'quotes' => QuoteListResource::collection($this->resource['quotes']),
            'opportunities' => OpportunityListResource::collection($this->resource['opportunities']),
            'events' => EventListResource::collection($this->resource['events']),
        ];
    }
}
