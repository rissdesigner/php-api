<?php

namespace App\Http\Requests;

class ContactIndexRequest extends PaginatedIndexRequest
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
            'type',
            'email',
            'job_title',
            'tax_id',
            'description',
            'client_at',
            'client_type',
            'user_id',
            'user_login',
            'user_name',
            'company_id',
            'company_name',
            'country_id',
            'contact_business_id',
            'status_id',
            'score',
            'language',
            'contact_method',
            'address_name',
            'phone',
            'updated_by',
            'created_at',
            'updated_at',
            'sales_goal',
            'sales_goal_payment',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [
            'filter.id' => ['sometimes', 'nullable', 'string', 'max:50'],
            'filter.slug' => ['sometimes', 'string', 'max:255'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.type' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.email' => ['sometimes', 'string', 'max:255'],
            'filter.job_title' => ['sometimes', 'string', 'max:255'],
            'filter.tax_id' => ['sometimes', 'string', 'max:255'],
            'filter.description' => ['sometimes', 'string', 'max:255'],
            'filter.client_at' => $this->dateFilterRules(),
            'filter.client_type' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.user_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.user_login' => ['sometimes', 'string', 'max:255'],
            'filter.user_name' => ['sometimes', 'string', 'max:255'],
            'filter.company_id' => ['sometimes', 'integer', 'min:1'],
            'filter.company_name' => ['sometimes', 'string', 'max:255'],
            'filter.country_id' => ['sometimes', 'integer', 'min:1'],
            'filter.contact_business_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.status_id' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.score' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.language' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.contact_method' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.address_name' => ['sometimes', 'string', 'max:255'],
            'filter.phone' => ['sometimes', 'string', 'max:255'],
            'filter.updated_by' => ['sometimes', 'integer', 'min:1'],
            'filter.created_at' => $this->dateFilterRules(),
            'filter.updated_at' => $this->dateFilterRules(),
            'filter.sales_goal' => $this->salesGoalFilterRules(),
            'filter.sales_goal_payment' => $this->salesGoalPaymentFilterRules(),
        ];
    }
}
