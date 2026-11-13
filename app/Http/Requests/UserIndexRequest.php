<?php

namespace App\Http\Requests;

use App\Enums\Language;
use Illuminate\Validation\Rule;

class UserIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'id',
            'name',
            'login',
            'role',
            'email',
            'email_verified_at',
            'last_login',
            'light_mode',
            'language',
            'job_title',
            'address_name',
            'company_id',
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
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.login' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.role' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'filter.email' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filter.email_verified_at' => $this->dateFilterRules(),
            'filter.last_login' => $this->dateFilterRules(),
            'filter.light_mode' => ['sometimes', 'boolean'],
            'filter.language' => ['sometimes', Rule::enum(Language::class)],
            'filter.job_title' => ['sometimes', 'string', 'max:100'],
            'filter.address_name' => ['sometimes', 'string', 'max:255'],
            'filter.company_id' => $this->integerListFilterRules(),
            'filter.created_at' => ['sometimes', 'date'],
            'filter.updated_at' => ['sometimes', 'date'],
        ];
    }
}
