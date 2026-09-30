<?php

namespace App\Http\Requests;

use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use Illuminate\Validation\Rule;

class StatusIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return ['id', 'code', 'name', 'name_spanish', 'order', 'priority', 'color', 'type', 'status'];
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
            'filter.name_spanish' => ['sometimes', 'string', 'max:255'],
            'filter.order' => ['sometimes', 'integer', 'min:1'],
            'filter.priority' => ['sometimes', 'integer', 'min:1'],
            'filter.color' => ['sometimes', 'string', 'max:7'],
            'filter.type' => ['sometimes', Rule::enum(StatusType::class)],
            'filter.status' => ['sometimes', Rule::enum(StatusLifecycle::class)],
        ];
    }

    public function sortColumn(): string
    {
        return ltrim((string) $this->input('sort', 'order'), '-');
    }

    public function sortDirection(): string
    {
        $sort = (string) $this->input('sort', 'order');

        return str_starts_with($sort, '-') ? 'desc' : 'asc';
    }
}
