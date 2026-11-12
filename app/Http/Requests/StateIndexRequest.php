<?php

namespace App\Http\Requests;

class StateIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return ['id', 'slug', 'name', 'country_id', 'created_at', 'updated_at'];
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
            'filter.slug' => ['sometimes', 'string', 'max:10'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.country_id' => $this->integerListFilterRules(),
        ];
    }
}
