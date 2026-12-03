<?php

namespace App\Http\Requests;

use App\Enums\EmailDocumentType;
use App\Enums\EmailStatus;

class EmailIndexRequest extends PaginatedIndexRequest
{
    /**
     * @return list<string>
     */
    protected function allowedColumns(): array
    {
        return [
            'id',
            'subject',
            'to',
            'bcc',
            'status',
            'user_id',
            'created_by',
            'documentable_type',
            'documentable_id',
            'created_at',
            'sent_at',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterFieldRules(): array
    {
        return [
            'filter.id' => ['sometimes', 'integer', 'min:1'],
            'filter.subject' => ['sometimes', 'string', 'max:255'],
            'filter.to' => ['sometimes', 'string', 'max:255'],
            'filter.bcc' => ['sometimes', 'string', 'max:255'],
            'filter.status' => $this->enumListFilterRules(EmailStatus::class),
            'filter.user_id' => $this->integerListFilterRules(),
            'filter.created_by' => $this->integerListFilterRules(),
            'filter.documentable_type' => $this->valueListFilterRules(EmailDocumentType::aliases()),
            'filter.documentable_id' => ['sometimes', 'integer', 'min:1'],
            'filter.created_at' => $this->dateFilterRules(),
            'filter.sent_at' => $this->dateFilterRules(),
        ];
    }
}
