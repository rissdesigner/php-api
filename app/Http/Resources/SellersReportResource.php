<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * Row of GET /reports/sellers, built by SellersReport: the user as in GET /users plus what they generated in
 * the period. Amounts are in MXN; deleted_at is set for a deleted user with records in the period.
 */
class SellersReportResource extends UserListResource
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
            'contacts_count' => (int) $this->getAttribute('contacts_count'),
            'opportunities_count' => (int) $this->getAttribute('opportunities_count'),
            'events_count' => (int) $this->getAttribute('events_count'),
            'quotes_count' => (int) $this->getAttribute('quotes_count'),
            'invoices_count' => (int) $this->getAttribute('invoices_count'),
            'payments_count' => (int) $this->getAttribute('payments_count'),
            'invoiced_amount' => $this->money('invoiced_amount'),
            'paid_amount' => $this->money('paid_amount'),
        ];
    }

    private function money(string $column): string
    {
        return number_format((float) $this->getAttribute($column), 2, '.', '');
    }
}
