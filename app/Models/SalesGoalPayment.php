<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesGoalPayment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'slug',
        'user_id',
        'sales_goal_id',
        'period',
        'score',
        'threshold_percent',
        'eligible',
        'bonus_base',
        'bonus_amount',
        'commission_percent',
        'commission_amount',
        'total_amount',
        'metrics',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period' => 'date',
            'score' => 'decimal:2',
            'threshold_percent' => 'decimal:2',
            'eligible' => 'boolean',
            'bonus_base' => 'decimal:2',
            'bonus_amount' => 'decimal:2',
            'commission_percent' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'metrics' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function salesGoal(): BelongsTo
    {
        return $this->belongsTo(SalesGoal::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesGoalPaymentItem::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The stored result, shaped like SalesGoalCalculator::evaluate().
     *
     * @return array<string, mixed>
     */
    public function result(): array
    {
        return [
            'score' => $this->score,
            'threshold_percent' => $this->threshold_percent,
            'eligible' => $this->eligible,
            'bonus_base' => $this->bonus_base,
            'bonus_amount' => $this->bonus_amount,
            'commission_percent' => $this->commission_percent,
            'commission_amount' => $this->commission_amount,
            'total_amount' => $this->total_amount,
            'metrics' => $this->metrics,
        ];
    }

    /**
     * @param  Builder<SalesGoalPayment>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'slug' => $query->whereLike('sales_goal_payments.slug', '%'.addcslashes((string) $value, '\\%_').'%'),
                'user_id' => $query->where('sales_goal_payments.user_id', $value),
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

        if (! in_array($column, ['id', 'slug', 'user_id', 'period', 'total_amount', 'created_at'], true)) {
            $query->orderBy('sales_goal_payments.id');

            return;
        }

        $query->orderBy('sales_goal_payments.'.$column, $direction)->orderBy('sales_goal_payments.id');
    }
}
