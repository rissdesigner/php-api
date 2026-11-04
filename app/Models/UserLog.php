<?php

namespace App\Models;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use Database\Factories\UserLogFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserLog extends Model
{
    /** @use HasFactory<UserLogFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'parent_id',
        'name',
        'type',
        'priority',
        'score',
        'description',
        'comment',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => LogVisibility::class,
            'priority' => LogPriority::class,
            'score' => 'integer',
        ];
    }

    /**
     * @param  Builder<UserLog>  $query
     */
    public function scopeVisibleTo(Builder $query, User $actor): void
    {
        $query->where(function (Builder $nested) use ($actor): void {
            $nested->where('type', LogVisibility::Public)
                ->orWhere('created_by', $actor->id);
        });
    }

    /**
     * @param  Builder<UserLog>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name', 'description', 'comment' => $query->whereLikeUnaccent(
                    'user_logs.'.$column,
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'type', 'priority' => $query->where('user_logs.'.$column, $value),
                'parent_id' => $value === 'null'
                    ? $query->whereNull('user_logs.parent_id')
                    : $query->where('user_logs.parent_id', $value),
                'created_by' => $query->where('user_logs.created_by', $value),
                'created_at', 'updated_at' => $query->whereDate('user_logs.'.$column, $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<UserLog>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        $sortable = [
            'id', 'name', 'type', 'priority', 'score', 'created_by', 'created_at', 'updated_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderByDesc('user_logs.id');

            return;
        }

        $query->orderBy('user_logs.'.$column, $direction);
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(UserLogAttachment::class);
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(UserLogReaction::class);
    }
}
