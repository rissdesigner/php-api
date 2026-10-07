<?php

namespace App\Http\Requests;

class PermissionIndexRequest extends PaginatedIndexRequest
{
    protected function defaultSort(): string
    {
        return 'id';
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'id',
            'group',
            'name',
            'description',
            'sort_order',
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
            'filter.group' => ['sometimes', 'string', 'max:255'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filter.sort_order' => ['sometimes', 'integer'],
            'filter.created_at' => ['sometimes', 'date'],
            'filter.users_count' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
