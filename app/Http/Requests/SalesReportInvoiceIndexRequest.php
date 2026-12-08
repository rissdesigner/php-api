<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesReportPeriod;
use App\Services\Reports\SalesReport;

class SalesReportInvoiceIndexRequest extends PaginatedIndexRequest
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
        return '-invoice_date';
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return array_values(array_unique([...SalesReport::INVOICE_SORTS, ...SalesReport::INVOICE_FILTERS]));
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
            'filter.sale_slug' => $text,
            'filter.contact_name' => $text,
            'filter.quote_slug' => $text,
            'filter.status_id' => $this->integerListFilterRules(),
            'filter.currency_id' => $this->integerListFilterRules(),
            'filter.user_id' => $this->integerListFilterRules(),
            'filter.subtotal' => $amount,
            'filter.discount' => $amount,
            'filter.tax' => $amount,
            'filter.total' => $amount,
            'filter.paid_amount' => $amount,
            'filter.balance' => $amount,
            'filter.payments_count' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'filter.invoice_date' => $this->dateFilterRules(),
            'filter.due_date' => $this->dateFilterRules(),
        ];
    }
}
