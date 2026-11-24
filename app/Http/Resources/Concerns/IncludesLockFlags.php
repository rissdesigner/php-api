<?php

namespace App\Http\Resources\Concerns;

/**
 * What the frontend may offer for the record, by its status and its related documents. It does not
 * include user permissions, which the frontend checks separately.
 */
trait IncludesLockFlags
{
    /**
     * @return array{can_edit: bool, can_change_status: bool, can_delete: bool}
     */
    protected function lockFlags(): array
    {
        return [
            'can_edit' => $this->resource->canEdit(),
            'can_change_status' => $this->resource->canChangeStatus(),
            'can_delete' => $this->resource->canDelete(),
        ];
    }
}
