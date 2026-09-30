<?php

namespace App\Http\Requests;

class ProfileIndexRequest extends PaginatedIndexRequest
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
            'description',
            'created_at',
            'users_count',
        ];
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
            'filter.description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filter.created_at' => ['sometimes', 'date'],
            'filter.users_count' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
