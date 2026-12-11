<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesReportPeriod;
use App\Services\Reports\SellersReport;

class SellersReportIndexRequest extends PaginatedIndexRequest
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
        return '-invoiced_amount';
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return SellersReport::SORTS;
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        $count = ['sometimes', 'nullable', 'integer', 'min:0'];
        $amount = ['sometimes', 'string', 'max:50'];

        return [
            'filter.id' => ['sometimes', 'integer', 'min:1'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.login' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.email' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filter.company_id' => $this->integerListFilterRules(),
            'filter.last_login' => $this->dateFilterRules(),
            'filter.contacts_count' => $count,
            'filter.opportunities_count' => $count,
            'filter.events_count' => $count,
            'filter.quotes_count' => $count,
            'filter.invoices_count' => $count,
            'filter.payments_count' => $count,
            'filter.invoiced_amount' => $amount,
            'filter.paid_amount' => $amount,
        ];
    }
}
