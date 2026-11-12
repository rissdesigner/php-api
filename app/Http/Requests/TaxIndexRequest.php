<?php

namespace App\Http\Requests;

use App\Enums\TaxType;

class TaxIndexRequest extends PaginatedIndexRequest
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
            'name_spanish',
            'description',
            'type',
            'rate',
            'country_id',
            'created_at',
            'updated_at',
        ];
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
            'filter.slug' => ['sometimes', 'string', 'max:100'],
            'filter.name' => ['sometimes', 'string', 'max:100'],
            'filter.name_spanish' => ['sometimes', 'string', 'max:100'],
            'filter.description' => ['sometimes', 'string', 'max:255'],
            'filter.type' => $this->enumListFilterRules(TaxType::class),
            'filter.rate' => ['sometimes', 'string', 'max:50'],
            'filter.country_id' => $this->integerListFilterRules(),
        ];
    }
}
