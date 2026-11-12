<?php

namespace App\Http\Requests;

class LostReasonIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return ['id', 'slug', 'name', 'name_spanish', 'created_at'];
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
            'filter.slug' => ['sometimes', 'string', 'max:50'],
            'filter.name' => ['sometimes', 'string', 'max:150'],
            'filter.name_spanish' => ['sometimes', 'string', 'max:150'],
        ];
    }
}
