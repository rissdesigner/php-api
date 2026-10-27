<?php

namespace App\Http\Requests;

use Illuminate\Support\Carbon;

class DashboardSummaryRequest extends DashboardRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'compare_from' => ['nullable', 'date_format:Y-m-d', 'required_with:compare_to'],
            'compare_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:compare_from', 'required_with:compare_from'],
        ];
    }

    /**
     * The period to compare against, calculated by the frontend; null when it was not sent.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function comparePeriod(): ?array
    {
        if (! $this->filled('compare_from')) {
            return null;
        }

        return [
            Carbon::createFromFormat('Y-m-d', $this->validated('compare_from'))->startOfDay(),
            Carbon::createFromFormat('Y-m-d', $this->validated('compare_to'))->endOfDay(),
        ];
    }
}
