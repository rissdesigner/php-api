<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Non-admin users only see records they own (user_id) or created (created_by).
 */
trait VisibleToOwner
{
    /**
     * @param  Builder<*>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $query->where(fn (Builder $owned) => $owned
            ->where($this->qualifyColumn('user_id'), $user->id)
            ->orWhere($this->qualifyColumn('created_by'), $user->id));
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->isAdmin()
            || $this->user_id === $user->id
            || $this->created_by === $user->id;
    }
}
