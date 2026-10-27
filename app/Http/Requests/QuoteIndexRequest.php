<?php

namespace App\Http\Requests;

class QuoteIndexRequest extends PaginatedIndexRequest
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
            'parent_quote_id',
            'parent_quote_slug',
            'contact_name',
            'expiration_date',
            'subtotal',
            'discount',
            'tax',
            'total',
            'created_by',
            'created_at',
            'updated_at',
            'open',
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
            'filter.parent_quote_slug' => ['sometimes', 'string', 'max:255'],
            'filter.status_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.user_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.currency_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.created_by' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.sale_id' => ['sometimes', 'integer', 'min:1'],
            'filter.parent_quote_id' => ['sometimes', 'integer', 'min:1'],
            'filter.subtotal' => ['sometimes', 'string', 'max:50'],
            'filter.discount' => ['sometimes', 'string', 'max:50'],
            'filter.tax' => ['sometimes', 'string', 'max:50'],
            'filter.total' => ['sometimes', 'string', 'max:50'],
            'filter.expiration_date' => $this->dateFilterRules(),
            'filter.created_at' => $this->dateFilterRules(),
            'filter.updated_at' => $this->dateFilterRules(),
            'filter.open' => ['sometimes', 'boolean'],
            'filter.sales_goal' => $this->salesGoalFilterRules(),
            'filter.sales_goal_payment' => $this->salesGoalPaymentFilterRules(),
        ];
    }
}
