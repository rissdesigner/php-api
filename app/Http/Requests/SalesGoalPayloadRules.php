<?php

namespace App\Http\Requests;

use App\Enums\SalesMetric;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait SalesGoalPayloadRules
{
    /**
     * @return array<string, mixed>
     */
    protected function salesGoalFieldRules(): array
    {
        return [
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m'],
            'bonus_amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'threshold_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'commission_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'metrics' => ['required', 'array', 'min:1'],
            'metrics.*.metric' => ['required', 'distinct', Rule::enum(SalesMetric::class)],
            'metrics.*.target' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'metrics.*.weight' => ['required', 'numeric', 'gt:0', 'max:100'],
        ];
    }

    protected function validateWeights(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $total = collect($this->input('metrics'))->reduce(
            fn (string $sum, array $metric): string => bcadd($sum, number_format((float) $metric['weight'], 2, '.', ''), 2),
            '0'
        );

        if (bccomp($total, '100', 2) !== 0) {
            $validator->errors()->add('metrics', __('The weights of the metrics must add up to 100.'));
        }
    }
}
