<?php

namespace App\Http\Requests;

class OpportunityIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['per_page'] = ['sometimes', 'integer', 'min:1', 'max:500'];

        return $rules;
    }

    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'id',
            'slug',
            'sale_slug',
            'name',
            'amount',
            'score',
            'contact_id',
            'contact_name',
            'status_id',
            'user_id',
            'currency_id',
            'sale_id',
            'lost_reason_id',
            'expected_close_date',
            'closed_at',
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
            'filter.id' => ['sometimes', 'integer', 'min:1'],
            'filter.slug' => ['sometimes', 'string', 'max:255'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.sale_slug' => ['sometimes', 'string', 'max:255'],
            'filter.contact_id' => ['sometimes', 'integer', 'min:1'],
            'filter.contact_name' => ['sometimes', 'string', 'max:255'],
            'filter.amount' => ['sometimes', 'string', 'max:50'],
            'filter.score' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.status_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.user_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.currency_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.sale_id' => ['sometimes', 'integer', 'min:1'],
            'filter.lost_reason_id' => ['sometimes', 'integer', 'min:1'],
            'filter.expected_close_date' => $this->dateFilterRules(),
            'filter.closed_at' => $this->dateFilterRules(),
            'filter.created_at' => $this->dateFilterRules(),
            'filter.updated_at' => $this->dateFilterRules(),
        ];
    }
}
