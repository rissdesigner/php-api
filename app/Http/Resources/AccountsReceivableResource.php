<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * Row of GET /reports/accounts-receivable, built by AccountsReceivableReport: the customer as in
 * GET /contacts plus its pending invoices of the period that are not drafts, in MXN, with paid amounts as of
 * `as_of`.
 * deleted_at is set for a deleted customer who still owes invoices of the period.
 */
class AccountsReceivableResource extends ContactListResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'deleted_at' => $this->deleted_at,
            'currency' => 'MXN',
            'total' => $this->money('total'),
            'paid_amount' => $this->money('paid_amount'),
            'balance' => $this->money('balance'),
            'overdue_amount' => $this->money('overdue_amount'),
            'invoices_count' => (int) $this->getAttribute('invoices_count'),
            'invoice_date' => $this->getAttribute('invoice_date'),
            'due_date' => $this->getAttribute('due_date'),
        ];
    }

    private function money(string $column): string
    {
        return number_format((float) $this->getAttribute($column), 2, '.', '');
    }
}
