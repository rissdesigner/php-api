<?php

namespace App\Http\Requests;

class CompanyIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'id', 'slug', 'name', 'legal_name', 'tax_id', 'contact_business_id', 'phone', 'email',
            'contact_name', 'created_at', 'updated_at',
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
            'filter.id' => $this->integerListFilterRules(),
            'filter.slug' => ['sometimes', 'string', 'max:255'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.legal_name' => ['sometimes', 'string', 'max:255'],
            'filter.tax_id' => ['sometimes', 'string', 'max:20'],
            'filter.phone' => ['sometimes', 'string', 'max:30'],
            'filter.email' => ['sometimes', 'string', 'max:255'],
            'filter.contact_name' => ['sometimes', 'string', 'max:255'],
            'filter.contact_business_id' => $this->integerListFilterRules(),
        ];
    }
}
