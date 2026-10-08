<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class SalesGoal extends Model
{
    use AppliesListFilters;

    private const SORTABLE_COLUMNS = [
        'id',
        'slug',
        'user_id',
        'period',
        'effective_to',
        'bonus_amount',
        'threshold_percent',
        'commission_percent',
        'created_at',
    ];

    /**
     * Capability flag without routes: lets a user see the summary and statements of every seller.
     */
    public const VIEW_ALL_PERMISSION = 'SALES_GOALS_VIEW_ALL';

    protected $fillable = [
        'slug',
        'user_id',
        'period',
        'effective_to',
        'bonus_amount',
        'threshold_percent',
        'commission_percent',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'period' => 'date',
            'effective_to' => 'date',
            'bonus_amount' => 'decimal:2',
            'threshold_percent' => 'decimal:2',
            'commission_percent' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(SalesGoalMetric::class)->orderBy('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalesGoalPayment::class);
    }

    /**
     * A goal applies from its period until a newer goal of the same seller starts or its
     * effective_to month ends, so one record covers every month without repeating it.
     *
     * @param  Builder<SalesGoal>  $query
     */
    public function scopeEffectiveAt(Builder $query, Carbon $period): void
    {
        $month = $period->copy()->startOfMonth()->toDateString();

        $query->whereDate('sales_goals.period', '<=', $month)
            ->whereNotExists(fn ($newer) => $newer->selectRaw('1')
                ->from('sales_goals as newer_goals')
                ->whereColumn('newer_goals.user_id', 'sales_goals.user_id')
                ->whereColumn('newer_goals.period', '>', 'sales_goals.period')
                ->whereDate('newer_goals.period', '<=', $month))
            ->where(fn (Builder $end) => $end->whereNull('sales_goals.effective_to')
                ->orWhereDate('sales_goals.effective_to', '>=', $month));
    }

    /**
     * @param  Builder<SalesGoal>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'slug' => $query->whereLike('sales_goals.slug', '%'.$this->escapeLike((string) $value).'%'),
                'user_id' => $this->constrainExactOrIn($query, 'sales_goals.user_id', (string) $value),
                'period', 'effective_to' => $this->constrainMonthMatch($query, 'sales_goals.'.$column, (string) $value),
                'effective_at' => $query->effectiveAt(Carbon::createFromFormat('!Y-m', (string) $value)),
                'bonus_amount', 'threshold_percent', 'commission_percent' => $this->constrainAmountMatch(
                    $query,
                    'sales_goals.'.$column,
                    (string) $value
                ),
                'created_at' => $this->constrainDateRange($query, 'sales_goals.created_at', (string) $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<SalesGoal>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        if ($column === 'validity') {
            $query->orderBy('sales_goals.period', $direction)
                ->orderBy('sales_goals.effective_to', $direction)
                ->orderBy('sales_goals.id');

            return;
        }

        if (! in_array($column, self::SORTABLE_COLUMNS, true)) {
            $query->orderBy('sales_goals.id');

            return;
        }

        $query->orderBy('sales_goals.'.$column, $direction)->orderBy('sales_goals.id');
    }

    /**
     * Months are stored as the first day, so "2026-10" or "2026" match as text.
     *
     * @param  Builder<SalesGoal>  $query
     */
    private function constrainMonthMatch(Builder $query, string $column, string $value): void
    {
        $value = trim($value);

        if ($value === '') {
            return;
        }

        $query->whereRaw('CAST('.$column.' AS CHAR) LIKE ?', ['%'.$this->escapeLike($value).'%']);
    }
}
