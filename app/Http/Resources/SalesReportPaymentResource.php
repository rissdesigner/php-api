<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * Row of GET /reports/sales/payments, built by SalesReport. user_* is the seller of the sale, or the owner of
 * the contact when the payment has no invoice (and so no sale).
 */
class SalesReportPaymentResource extends PaymentResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'amount_mxn' => number_format((float) $this->amount_mxn, 2, '.', ''),
            'user_id' => $this->user_id,
            'user_name' => $this->user_name,
            'user_login' => $this->user_login,
        ];
    }
}
