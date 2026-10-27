<?php

namespace App\Http\Requests;

class SalesGoalPaymentIndexRequest extends PaginatedIndexRequest
{
    protected function defaultSort(): string
    {
        return '-period';
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return ['id', 'slug', 'period', 'users_count', 'bonus_amount', 'commission_amount', 'total_amount', 'created_at'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [
            'filter.id' => ['sometimes', 'integer', 'min:1'],
            'filter.slug' => ['sometimes', 'string', 'max:255'],
            'filter.period' => ['sometimes', 'date_format:Y-m'],
        ];
    }
}
