<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesReportPeriod;
use App\Services\Reports\OpportunityFollowUpReport;

class OpportunityFollowUpIndexRequest extends PaginatedIndexRequest
{
    use ValidatesReportPeriod;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->periodRules(),
        ];
    }

    protected function defaultSort(): string
    {
        return '-last_activity_at';
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return array_keys(OpportunityFollowUpReport::SORTS);
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        $text = ['sometimes', 'string', 'max:255'];
        $amount = ['sometimes', 'string', 'max:50'];
        $count = ['sometimes', 'nullable', 'integer', 'min:0'];

        return [
            'filter.id' => ['sometimes', 'integer', 'min:1'],
            'filter.slug' => $text,
            'filter.name' => $text,
            'filter.sale_slug' => $text,
            'filter.contact_name' => $text,
            'filter.invoice_slug' => $text,
            'filter.score' => $this->integerListFilterRules(),
            'filter.user_id' => $this->integerListFilterRules(),
            'filter.status_id' => $this->integerListFilterRules(),
            'filter.currency_id' => $this->integerListFilterRules(),
            'filter.invoice_status_id' => $this->integerListFilterRules(),
            'filter.amount' => $amount,
            'filter.paid_amount' => $amount,
            'filter.balance' => $amount,
            'filter.quotes_count' => $count,
            'filter.payments_count' => $count,
            'filter.events_count' => $count,
            'filter.idle_days' => $count,
            'filter.created_at' => $this->dateFilterRules(),
            'filter.expected_close_date' => $this->dateFilterRules(),
            'filter.invoice_due_date' => $this->dateFilterRules(),
            'filter.next_event_at' => $this->dateFilterRules(),
            'filter.last_activity_at' => $this->dateFilterRules(),
        ];
    }
}
