<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesReportPeriod;
use App\Services\Reports\SalesReport;

class SalesReportPaymentIndexRequest extends PaginatedIndexRequest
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
        return '-payment_date';
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return array_values(array_unique([...SalesReport::PAYMENT_SORTS, ...SalesReport::PAYMENT_FILTERS]));
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        $text = ['sometimes', 'string', 'max:255'];
        $amount = ['sometimes', 'string', 'max:50'];

        return [
            'filter.id' => ['sometimes', 'integer', 'min:1'],
            'filter.slug' => $text,
            'filter.reference' => $text,
            'filter.contact_name' => $text,
            'filter.invoice_slug' => $text,
            'filter.invoice_id' => ['sometimes', 'integer', 'min:1'],
            'filter.status_id' => $this->integerListFilterRules(),
            'filter.currency_id' => $this->integerListFilterRules(),
            'filter.payment_method_id' => $this->integerListFilterRules(),
            'filter.user_id' => $this->integerListFilterRules(),
            'filter.amount' => $amount,
            'filter.exchange_rate' => $amount,
            'filter.amount_mxn' => $amount,
            'filter.payment_date' => $this->dateFilterRules(),
        ];
    }
}
