<?php

namespace App\Services\Concerns;

use App\Models\Status;
use Illuminate\Validation\ValidationException;

/**
 * Shared rules for records that use the statuses catalog: frozen, completed or cancelled records are
 * read-only (only their status can change), and CRM documents with live related documents are locked.
 */
trait GuardsLockedRecords
{
    private function assertEditable(?Status $status): void
    {
        if ($status?->locksEditing()) {
            throw ValidationException::withMessages([
                'status_id' => __('The record cannot be modified in its current status.'),
            ]);
        }
    }

    private function assertHasNoBlockingDocuments(bool $hasBlockingDocuments): void
    {
        if ($hasBlockingDocuments) {
            throw ValidationException::withMessages([
                'status_id' => __('The record cannot be modified or deleted because it has related documents.'),
            ]);
        }
    }
}
