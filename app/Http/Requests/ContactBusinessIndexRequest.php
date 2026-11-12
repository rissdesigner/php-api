<?php

namespace App\Http\Requests;

class ContactBusinessIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return ['id', 'slug', 'name', 'type', 'country_id', 'created_at'];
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
            'filter.id' => ['sometimes', 'integer', 'min:1'],
            'filter.slug' => ['sometimes', 'string', 'max:255'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.type' => $this->valueListFilterRules(['company', 'person']),
            'filter.country_id' => $this->integerListFilterRules(),
        ];
    }
}
