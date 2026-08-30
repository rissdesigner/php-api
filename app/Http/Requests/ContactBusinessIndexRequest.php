<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class ContactBusinessIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return ['id', 'code', 'name', 'type', 'country_id'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [
            'filter.id' => ['sometimes', 'integer', 'min:1'],
            'filter.code' => ['sometimes', 'string', 'max:255'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.type' => ['sometimes', Rule::in(['company', 'person'])],
            'filter.country_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
