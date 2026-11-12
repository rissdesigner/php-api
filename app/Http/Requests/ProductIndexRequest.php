<?php

namespace App\Http\Requests;

use App\Enums\ProductType;

class ProductIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'id',
            'type',
            'name',
            'slug',
            'price_unit',
            'currency_id',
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
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.slug' => ['sometimes', 'string', 'max:255'],
            'filter.type' => $this->enumListFilterRules(ProductType::class),
            'filter.price_unit' => ['sometimes', 'string', 'max:50'],
            'filter.currency_id' => $this->integerListFilterRules(),
        ];
    }
}
