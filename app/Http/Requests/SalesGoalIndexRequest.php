<?php

namespace App\Http\Requests;

class SalesGoalIndexRequest extends PaginatedIndexRequest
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
        return [
            'id',
            'slug',
            'user_id',
            'period',
            'effective_to',
            'effective_at',
            'validity',
            'bonus_amount',
            'threshold_percent',
            'commission_percent',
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
            'filter.user_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.period' => ['sometimes', 'string', 'max:20'],
            'filter.effective_to' => ['sometimes', 'string', 'max:20'],
            'filter.effective_at' => ['sometimes', 'date_format:Y-m'],
            'filter.bonus_amount' => ['sometimes', 'string', 'max:50'],
            'filter.threshold_percent' => ['sometimes', 'string', 'max:50'],
            'filter.commission_percent' => ['sometimes', 'string', 'max:50'],
            'filter.created_at' => $this->dateFilterRules(),
        ];
    }
}
