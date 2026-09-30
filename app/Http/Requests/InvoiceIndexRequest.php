<?php

namespace App\Http\Requests;

class InvoiceIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'id',
            'slug',
            'contact_id',
            'status_id',
            'currency_id',
            'sale_id',
            'quote_id',
            'invoice_date',
            'due_date',
            'subtotal',
            'tax',
            'total',
            'created_at',
            'updated_at',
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
            'filter.status_id' => ['sometimes', 'integer', 'min:1'],
            'filter.currency_id' => ['sometimes', 'integer', 'min:1'],
            'filter.sale_id' => ['sometimes', 'integer', 'min:1'],
            'filter.quote_id' => ['sometimes', 'integer', 'min:1'],
            'filter.invoice_date' => ['sometimes', 'date'],
            'filter.due_date' => ['sometimes', 'date'],
            'filter.created_at' => $this->dateFilterRules(),
            'filter.updated_at' => $this->dateFilterRules(),
        ];
    }
}
