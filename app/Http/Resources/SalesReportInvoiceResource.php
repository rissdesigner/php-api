<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * Row of GET /reports/sales/invoices, built by SalesReport. paid_amount and balance are as of the end of
 * the period; a cancelled invoice has no balance. user_* is the seller of the sale.
 */
class SalesReportInvoiceResource extends InvoiceListResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seller = $this->sale?->user;

        return [
            ...parent::toArray($request),
            'balance' => number_format((float) $this->getAttribute('balance'), 2, '.', ''),
            'payments_count' => (int) $this->payments_count,
            'user_id' => $this->user_id,
            'user_name' => $seller?->name,
            'user_login' => $seller?->login,
        ];
    }
}
