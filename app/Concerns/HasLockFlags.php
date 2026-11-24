<?php

namespace App\Concerns;

use Closure;

/**
 * Records exposing can_edit / can_change_status / can_delete. List endpoints preload the related-document
 * checks with the model's withLockFlags() scope, so these flags do not run one query per row.
 */
trait HasLockFlags
{
    private function preloadedExists(string $attribute, Closure $exists): bool
    {
        return array_key_exists($attribute, $this->attributes)
            ? (bool) $this->attributes[$attribute]
            : $exists();
    }
}
