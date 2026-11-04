<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesGoalPayment extends Model
{
    use SoftDeletes;

    public const UPDATED_AT = null;

    protected $fillable = [
        'slug',
        'period',
        'users_count',
        'bonus_amount',
        'commission_amount',
        'total_amount',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period' => 'date',
            'users_count' => 'integer',
            'bonus_amount' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(SalesGoalPaymentUser::class)->orderBy('user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<SalesGoalPayment>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'slug' => $query->whereLikeUnaccent('sales_goal_payments.slug', '%'.addcslashes((string) $value, '\\%_').'%'),
                'period' => $query->whereDate('sales_goal_payments.period', $value.'-01'),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<SalesGoalPayment>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        if (! in_array($column, ['id', 'slug', 'period', 'users_count', 'bonus_amount', 'commission_amount', 'total_amount', 'created_at'], true)) {
            $query->orderBy('sales_goal_payments.id');

            return;
        }

        $query->orderBy('sales_goal_payments.'.$column, $direction)->orderBy('sales_goal_payments.id');
    }
}
