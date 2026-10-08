<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Non-admin users only see records whose sale they own (sales.user_id) or that they created (created_by).
 */
trait VisibleThroughSale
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
            ->where($this->qualifyColumn('created_by'), $user->id)
            ->orWhereHas('sale', fn (Builder $sale) => $sale->where('user_id', $user->id)));
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->isAdmin()
            || $this->created_by === $user->id
            || $this->sale?->user_id === $user->id;
    }
}
