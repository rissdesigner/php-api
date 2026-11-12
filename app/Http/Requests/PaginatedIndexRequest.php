<?php

namespace App\Http\Requests;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PaginatedIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ];

        $columns = $this->allowedColumns();

        if ($columns === []) {
            return $rules;
        }

        $columnPattern = implode('|', $columns);

        return array_merge($rules, [
            'sort' => ['sometimes', 'string', 'regex:/^-?('.$columnPattern.')$/'],
            'filter' => ['sometimes', 'array'],
        ], $this->filterFieldRules());
    }

    public function withValidator(Validator $validator): void
    {
        $columns = $this->allowedColumns();

        if ($columns === []) {
            return;
        }

        $validator->after(function (Validator $validator) use ($columns): void {
            $filters = $this->input('filter', []);

            if (! is_array($filters)) {
                return;
            }

            foreach (array_keys($filters) as $column) {
                if (! in_array($column, $columns, true)) {
                    $validator->errors()->add(
                        'filter.'.$column,
                        __('validation.in', ['attribute' => 'filter.'.$column])
                    );
                }
            }
        });
    }

    public function page(): int
    {
        return $this->integer('page', 1);
    }

    public function perPage(): int
    {
        return $this->integer('per_page', 20);
    }

    public function sortColumn(): string
    {
        return ltrim((string) $this->input('sort', $this->defaultSort()), '-');
    }

    public function sortDirection(): string
    {
        $sort = (string) $this->input('sort', $this->defaultSort());

        return str_starts_with($sort, '-') ? 'desc' : 'asc';
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return collect($this->input('filter', []))
            ->reject(fn (mixed $value): bool => $value === null || $value === '')
            ->all();
    }

    protected function defaultSort(): string
    {
        return '-id';
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [];
    }

    /**
     * `<user_id>:<YYYY-MM>`, as GET /sales-goals/compliance builds it in `list_filter`.
     *
     * @return list<string>
     */
    protected function salesGoalFilterRules(): array
    {
        return ['sometimes', 'string', 'regex:/^\d+:\d{4}-(0[1-9]|1[0-2])$/'];
    }

    /**
     * `<sales_goal_payment_id>:<user_id>`, as GET /sales-goal-payment/{id} builds it in `list_filter`.
     *
     * @return list<string>
     */
    protected function salesGoalPaymentFilterRules(): array
    {
        return ['sometimes', 'string', 'regex:/^\d+:\d+$/'];
    }

    /**
     * Comma-separated ids for integer columns: PostgreSQL rejects comparing them with non-numeric text.
     *
     * @return list<string>
     */
    protected function integerListFilterRules(): array
    {
        return ['sometimes', 'nullable', 'string', 'max:2000', 'regex:/^[\d\s,]+$/'];
    }

    /**
     * Comma-separated values of a backed enum, e.g. "product,service" from a multiselect filter.
     *
     * @param  class-string<BackedEnum>  $enum
     * @return list<string>
     */
    protected function enumListFilterRules(string $enum): array
    {
        return $this->valueListFilterRules(array_map(
            fn (BackedEnum $case): string => (string) $case->value,
            $enum::cases()
        ));
    }

    /**
     * Comma-separated values from a fixed set, e.g. "company,person" from a multiselect filter.
     *
     * @param  list<string>  $values
     * @return list<string>
     */
    protected function valueListFilterRules(array $values): array
    {
        $value = '(?:'.implode('|', array_map(
            fn (string $item): string => preg_quote($item, '/'),
            $values
        )).')';

        return ['sometimes', 'nullable', 'string', 'max:255', 'regex:/^\s*'.$value.'\s*(?:,\s*'.$value.'\s*)*$/'];
    }

    /**
     * @return list<mixed>
     */
    protected function dateFilterRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'string',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || $value === '') {
                    return;
                }

                if (! preg_match('/^\d{4}-\d{2}-\d{2}(,\d{4}-\d{2}-\d{2})?$/', $value)) {
                    $fail(__('validation.date', ['attribute' => $attribute]));

                    return;
                }

                foreach (explode(',', $value) as $date) {
                    $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $date);

                    if (! $parsed || $parsed->format('Y-m-d') !== $date) {
                        $fail(__('validation.date', ['attribute' => $attribute]));

                        return;
                    }
                }
            },
        ];
    }
}
