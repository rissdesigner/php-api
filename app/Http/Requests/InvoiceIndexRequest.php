<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Validation\Rule;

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
            'user_id',
            'currency_id',
            'sale_id',
            'sale_slug',
            'quote_id',
            'quote_slug',
            'contact_name',
            'invoice_date',
            'due_date',
            'paid_at',
            'subtotal',
            'discount',
            'tax',
            'total',
            'created_by',
            'created_at',
            'updated_at',
            'pending',
            'receivable',
            'as_of',
            'sales_goal',
            'sales_goal_payment',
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
            'filter.sale_slug' => ['sometimes', 'string', 'max:255'],
            'filter.quote_slug' => ['sometimes', 'string', 'max:255'],
            'filter.status_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.user_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.currency_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.created_by' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.sale_id' => ['sometimes', 'integer', 'min:1'],
            'filter.quote_id' => ['sometimes', 'integer', 'min:1'],
            'filter.subtotal' => ['sometimes', 'string', 'max:50'],
            'filter.discount' => ['sometimes', 'string', 'max:50'],
            'filter.tax' => ['sometimes', 'string', 'max:50'],
            'filter.total' => ['sometimes', 'string', 'max:50'],
            'filter.invoice_date' => $this->dateFilterRules(),
            'filter.due_date' => $this->dateFilterRules(),
            'filter.paid_at' => $this->dateFilterRules(),
            'filter.created_at' => $this->dateFilterRules(),
            'filter.updated_at' => $this->dateFilterRules(),
            'filter.pending' => ['sometimes', 'boolean'],
            'filter.receivable' => ['sometimes', Rule::in(['all', 'overdue', ...array_keys(Invoice::RECEIVABLE_BUCKETS)])],
            'filter.as_of' => ['sometimes', 'date_format:Y-m-d'],
            'filter.sales_goal' => $this->salesGoalFilterRules(),
            'filter.sales_goal_payment' => $this->salesGoalPaymentFilterRules(),
        ];
    }
}
