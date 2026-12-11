<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Support\Carbon;

/**
 * Inclusive `date_from`/`date_to` period (Y-m-d) of the dashboard and the reports, calculated by the frontend.
 */
trait ValidatesReportPeriod
{
    /**
     * @return array<string, list<string>>
     */
    protected function periodRules(): array
    {
        return [
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    /**
     * Day (Y-m-d) the report measures overdue invoices at. The frontend sends it because "today" depends on
     * the app's time zone, not on the API's.
     *
     * @return array<string, list<string>>
     */
    protected function asOfRules(): array
    {
        return ['as_of' => ['required', 'date_format:Y-m-d']];
    }

    public function asOf(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->validated('as_of'))->startOfDay();
    }

    public function dateFrom(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->validated('date_from'))->startOfDay();
    }

    public function dateTo(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->validated('date_to'))->endOfDay();
    }
}
