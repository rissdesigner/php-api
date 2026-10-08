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
        return ['id', 'slug', 'user_id', 'period', 'total_amount', 'created_at'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [
            'filter.id' => ['sometimes', 'integer', 'min:1'],
            'filter.slug' => ['sometimes', 'string', 'max:255'],
            'filter.user_id' => ['sometimes', 'integer', 'min:1'],
            'filter.period' => ['sometimes', 'date_format:Y-m'],
        ];
    }
}
