<?php

namespace App\Http\Requests;

class AssistantConversationIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return ['search'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [
            'filter.search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
