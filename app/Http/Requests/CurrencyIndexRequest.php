<?php

namespace App\Http\Requests;

class CurrencyIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'id',
            'slug',
            'name',
            'rate',
        ];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [
            'filter.name' => ['sometimes', 'string', 'max:100'],
            'filter.slug' => ['sometimes', 'string', 'max:10'],
        ];
    }
}
