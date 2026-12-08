<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * Payment of an expanded row of the sales report; counts_toward_paid tells whether it adds to the invoice's
 * paid amount as of the end of the period (applied and dated up to date_to).
 */
class SalesReportInvoicePaymentResource extends PaymentResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'counts_toward_paid' => (bool) $this->counts_toward_paid,
        ];
    }
}
