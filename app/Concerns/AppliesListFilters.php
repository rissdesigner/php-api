<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait AppliesListFilters
{
    /**
     * @param  Builder<*>  $query
     */
    protected function constrainExactOrIn(Builder $query, string $column, string $value): void
    {
        $values = $this->csvValues($value);

        if ($values === []) {
            return;
        }

        if (count($values) === 1) {
            $query->where($column, $values[0]);

            return;
        }

        $query->whereIn($column, $values);
    }

    /**
     * @param  Builder<*>  $query
     */
    protected function constrainDateRange(Builder $query, string $column, string $value): void
    {
        $dates = $this->csvValues($value);

        if ($dates === []) {
            return;
        }

        $query->whereBetween($column, [
            $dates[0].' 00:00:00',
            ($dates[1] ?? $dates[0]).' 23:59:59',
        ]);
    }

    /**
     * @param  Builder<*>  $query
     */
    protected function constrainDateOnlyRange(Builder $query, string $column, string $value): void
    {
        $dates = $this->csvValues($value);

        if ($dates === []) {
            return;
        }

        $query->whereDate($column, '>=', $dates[0])
            ->whereDate($column, '<=', $dates[1] ?? $dates[0]);
    }

    /**
     * @param  Builder<*>  $query
     */
    protected function constrainAmountMatch(Builder $query, string $column, string $value): void
    {
        $normalized = preg_replace('/[^\d.]/', '', $value) ?? '';
        $normalized = rtrim($normalized, '.');

        if ($normalized === '') {
            return;
        }

        $query->whereRaw(
            'CAST('.$column.' AS CHAR) LIKE ?',
            ['%'.$this->escapeLike($normalized).'%']
        );
    }

    /**
     * @return list<string>
     */
    protected function csvValues(string $value): array
    {
        return array_values(array_filter(
            array_map(trim(...), explode(',', $value)),
            fn (string $part): bool => $part !== ''
        ));
    }

    protected function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
