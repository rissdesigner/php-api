<?php

namespace App\Http\Requests;

class ContactOriginIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return ['id', 'code', 'name', 'name_spanish', 'created_at'];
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
            'filter.code' => ['sometimes', 'string', 'max:50'],
            'filter.name' => ['sometimes', 'string', 'max:100'],
            'filter.name_spanish' => ['sometimes', 'string', 'max:100'],
        ];
    }
}
