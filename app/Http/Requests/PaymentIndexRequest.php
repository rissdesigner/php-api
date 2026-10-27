<?php

namespace App\Http\Requests;

class PaymentIndexRequest extends PaginatedIndexRequest
{
    protected function defaultSort(): string
    {
        return '-payment_date';
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'id',
            'slug',
            'contact_id',
            'contact_name',
            'invoice_id',
            'invoice_slug',
            'status_id',
            'user_id',
            'currency_id',
            'payment_method_id',
            'amount',
            'exchange_rate',
            'payment_date',
            'created_at',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [
            'filter.id' => ['sometimes', 'integer', 'min:1'],
            'filter.slug' => ['sometimes', 'string', 'max:255'],
            'filter.contact_id' => ['sometimes', 'integer', 'min:1'],
            'filter.contact_name' => ['sometimes', 'string', 'max:255'],
            'filter.invoice_id' => ['sometimes', 'integer', 'min:1'],
            'filter.invoice_slug' => ['sometimes', 'string', 'max:255'],
            'filter.status_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.user_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.currency_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.payment_method_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.amount' => ['sometimes', 'string', 'max:50'],
            'filter.exchange_rate' => ['sometimes', 'string', 'max:50'],
            'filter.payment_date' => $this->dateFilterRules(),
            'filter.created_at' => $this->dateFilterRules(),
        ];
    }
}
