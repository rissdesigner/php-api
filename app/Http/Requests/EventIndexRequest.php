<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class EventIndexRequest extends PaginatedIndexRequest
{
    protected function defaultSort(): string
    {
        return '-start_at';
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'id',
            'slug',
            'name',
            'event_type_id',
            'status_id',
            'direction',
            'outcome',
            'user_id',
            'contact_id',
            'contact_name',
            'sale_id',
            'opportunity_id',
            'location',
            'start_at',
            'duration_seconds',
            'end_at',
            'completed_at',
            'created_at',
            'agenda',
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
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.event_type_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.status_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.direction' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.outcome' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.user_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.contact_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.contact_name' => ['sometimes', 'string', 'max:255'],
            'filter.sale_id' => ['sometimes', 'integer', 'min:1'],
            'filter.opportunity_id' => ['sometimes', 'integer', 'min:1'],
            'filter.location' => ['sometimes', 'string', 'max:255'],
            'filter.start_at' => $this->dateFilterRules(),
            'filter.end_at' => $this->dateFilterRules(),
            'filter.completed_at' => $this->dateFilterRules(),
            'filter.created_at' => $this->dateFilterRules(),
            'filter.agenda' => ['sometimes', Rule::in(['overdue', 'today'])],
            'filter.as_of' => ['sometimes', 'date_format:Y-m-d'],
            'filter.sales_goal' => $this->salesGoalFilterRules(),
            'filter.sales_goal_payment' => $this->salesGoalPaymentFilterRules(),
        ];
    }
}
