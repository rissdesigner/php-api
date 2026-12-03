<?php

namespace App\Models;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use Database\Factories\SaleLogFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SaleLog extends Model
{
    /** @use HasFactory<SaleLogFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'sale_id',
        'parent_id',
        'name',
        'type',
        'priority',
        'score',
        'description',
        'comment',
        'email_id',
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
     * @param  Builder<SaleLog>  $query
     */
    public function scopeVisibleTo(Builder $query, User $actor): void
    {
        $query->where(function (Builder $nested) use ($actor): void {
            $nested->where('type', LogVisibility::Public)
                ->orWhere('created_by', $actor->id);
        });
    }

    /**
     * @param  Builder<SaleLog>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name', 'description', 'comment' => $query->whereLikeUnaccent(
                    'sale_logs.'.$column,
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'type', 'priority' => $query->where('sale_logs.'.$column, $value),
                'parent_id' => $value === 'null'
                    ? $query->whereNull('sale_logs.parent_id')
                    : $query->where('sale_logs.parent_id', $value),
                'created_by' => $query->where('sale_logs.created_by', $value),
                'created_at', 'updated_at' => $query->whereDate('sale_logs.'.$column, $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<SaleLog>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        $sortable = [
            'id', 'name', 'type', 'priority', 'score', 'created_by', 'created_at', 'updated_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderByDesc('sale_logs.id');

            return;
        }

        $query->orderBy('sale_logs.'.$column, $direction);
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(SaleLog::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(SaleLog::class, 'parent_id');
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
        return $this->hasMany(SaleLogAttachment::class);
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(SaleLogReaction::class);
    }
}
