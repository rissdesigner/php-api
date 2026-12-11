<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesReportPeriod;
use App\Services\Reports\AccountsReceivableReport;

class AccountsReceivableIndexRequest extends PaginatedIndexRequest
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
            ...$this->asOfRules(),
        ];
    }

    protected function defaultSort(): string
    {
        return '-balance';
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return AccountsReceivableReport::SORTS;
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        $text = ['sometimes', 'string', 'max:255'];
        $amount = ['sometimes', 'string', 'max:50'];

        return [
            'filter.id' => ['sometimes', 'string', 'max:50'],
            'filter.slug' => $text,
            'filter.name' => $text,
            'filter.type' => $this->valueListFilterRules(['company', 'person']),
            'filter.email' => $text,
            'filter.job_title' => $text,
            'filter.phone' => $text,
            'filter.score' => $this->integerListFilterRules(),
            'filter.user_id' => $this->integerListFilterRules(),
            'filter.total' => $amount,
            'filter.paid_amount' => $amount,
            'filter.balance' => $amount,
            'filter.overdue_amount' => $amount,
            'filter.invoices_count' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'filter.invoice_date' => $this->dateFilterRules(),
            'filter.due_date' => $this->dateFilterRules(),
        ];
    }
}
