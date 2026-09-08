<?php

namespace App\Http\Requests;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use Illuminate\Validation\Rule;

class ContactLogIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'name',
            'description',
            'comment',
            'type',
            'priority',
            'parent_id',
            'created_by',
            'created_at',
            'updated_at',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [
            'filter.name' => ['sometimes', 'string', 'max:300'],
            'filter.description' => ['sometimes', 'string', 'max:255'],
            'filter.comment' => ['sometimes', 'string', 'max:255'],
            'filter.type' => ['sometimes', Rule::enum(LogVisibility::class)],
            'filter.priority' => ['sometimes', Rule::enum(LogPriority::class)],
            'filter.parent_id' => ['sometimes', 'nullable', 'string', 'max:20'],
            'filter.created_by' => ['sometimes', 'integer', 'min:1'],
            'filter.created_at' => ['sometimes', 'date'],
            'filter.updated_at' => ['sometimes', 'date'],
        ];
    }
}
