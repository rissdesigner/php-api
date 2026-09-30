<?php

namespace App\Http\Requests;

use App\Enums\TagType;
use Illuminate\Validation\Rule;

class TagIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return ['id', 'name', 'name_spanish', 'type'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.type' => ['sometimes', Rule::enum(TagType::class)],
        ];
    }
}
