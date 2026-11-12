<?php

namespace App\Http\Requests;

class CountryIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return ['id', 'slug', 'name', 'calling_code', 'currency_id', 'created_at', 'updated_at'];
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
            'filter.slug' => ['sometimes', 'string', 'max:2'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.calling_code' => ['sometimes', 'string', 'max:5'],
            'filter.currency_id' => $this->integerListFilterRules(),
        ];
    }
}
