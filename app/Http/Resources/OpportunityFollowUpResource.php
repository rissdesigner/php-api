<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Row of GET /reports/opportunity-follow-up, built by OpportunityFollowUpReport. Amounts are in the currency
 * of the document they come from (`amount_source`); invoice_* is the latest invoice that is not cancelled.
 */
class OpportunityFollowUpResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $currency = $this->resource->getRelation('reportCurrency');
        $invoiceStatus = $this->resource->getRelation('invoiceStatus');

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'sale_id' => $this->sale_id,
            'sale_slug' => $this->sale_slug,
            'contact_id' => $this->contact_id,
            'contact_name' => $this->contact_name,
            'score' => $this->score,
            'user_id' => $this->user_id,
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'user_login' => $this->whenLoaded('user', fn () => $this->user?->login),
            'status_id' => $this->status_id,
            'status' => new StatusResource($this->whenLoaded('status')),
            'currency_id' => $this->report_currency_id,
            'currency' => $currency ? new CurrencyResource($currency) : null,
            'amount_source' => $this->amount_source,
            'amount' => $this->decimal($this->report_amount),
            'paid_amount' => $this->decimal($this->paid_amount),
            'balance' => $this->decimal($this->balance),
            'invoice_id' => $this->invoice_id,
            'invoice_slug' => $this->invoice_slug,
            'invoice_status_id' => $this->invoice_status_id,
            'invoice_status' => $invoiceStatus ? new StatusResource($invoiceStatus) : null,
            'invoice_due_date' => $this->invoice_due_date,
            'invoices_count' => (int) $this->invoices_count,
            'quotes_count' => (int) $this->quotes_count,
            'payments_count' => (int) $this->payments_count,
            'events_count' => (int) $this->events_count,
            'expected_close_date' => $this->expected_close_date,
            'next_event_at' => $this->next_event_at,
            'created_at' => $this->created_at,
            'last_activity_at' => $this->last_activity_at,
            'idle_days' => (int) $this->idle_days,
        ];
    }

    private function decimal(mixed $value): string
    {
        return number_format(round((float) $value, 2), 2, '.', '');
    }
}
