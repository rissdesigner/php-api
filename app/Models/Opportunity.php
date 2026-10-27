<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Concerns\FiltersBySalesGoal;
use App\Concerns\VisibleThroughSale;
use App\Enums\StatusLifecycle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Opportunity extends Model
{
    use AppliesListFilters, FiltersBySalesGoal, SoftDeletes, VisibleThroughSale;

    protected $fillable = [
        'slug',
        'sale_id',
        'contact_id',
        'name',
        'description',
        'notes',
        'currency_id',
        'amount',
        'score',
        'user_id',
        'status_id',
        'lost_reason_id',
        'expected_close_date',
        'closed_at',
        'created_by',
        'deleted_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'score' => 'integer',
            'expected_close_date' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function lostReason(): BelongsTo
    {
        return $this->belongsTo(LostReason::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'opportunity_tags')->orderBy('tags.name');
    }

    public function hasBlockingInvoice(): bool
    {
        return Invoice::query()
            ->where('sale_id', $this->sale_id)
            ->whereNotNull('quote_id')
            ->blocking()
            ->exists();
    }

    /**
     * Closed opportunities: `won` (completed status) or `lost` (cancelled status).
     *
     * @param  Builder<Opportunity>  $query
     */
    public function scopeOutcome(Builder $query, string $outcome): void
    {
        $query->whereHas(
            'status',
            fn (Builder $status) => $status->lifecycle($outcome === 'won' ? StatusLifecycle::Completed : StatusLifecycle::Cancel)
        );
    }

    /**
     * @param  Builder<Opportunity>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name', 'slug' => $query->whereLike(
                    'opportunities.'.$column,
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'sale_slug' => $query->whereHas(
                    'sale',
                    fn (Builder $sale) => $sale->whereLike(
                        'sales.slug',
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                'contact_name' => $query->whereHas(
                    'contact',
                    fn (Builder $contact) => $contact->whereLike(
                        'contacts.name',
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                'amount' => $this->constrainAmountMatch($query, (string) $value),
                'contact_id', 'sale_id', 'lost_reason_id' => $query->where(
                    'opportunities.'.$column,
                    $value
                ),
                'status_id', 'user_id', 'currency_id', 'score' => $this->constrainExactOrIn(
                    $query,
                    'opportunities.'.$column,
                    (string) $value
                ),
                'id' => $query->where('opportunities.id', $value),
                'outcome' => $query->outcome((string) $value),
                'expected_close_date' => $this->constrainDateOnlyRange(
                    $query,
                    'opportunities.expected_close_date',
                    (string) $value
                ),
                'closed_at', 'created_at', 'updated_at' => $this->constrainDateRange(
                    $query,
                    'opportunities.'.$column,
                    (string) $value
                ),
                'sales_goal' => $query->countedInSalesGoal((string) $value),
                'sales_goal_payment' => $query->appliedInSalesGoalPayment((string) $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Opportunity>  $query
     */
    private function constrainAmountMatch(Builder $query, string $value): void
    {
        $normalized = preg_replace('/[^\d.]/', '', $value) ?? '';
        $normalized = rtrim($normalized, '.');

        if ($normalized === '') {
            return;
        }

        $query->whereRaw(
            'CAST(opportunities.amount AS CHAR) LIKE ?',
            ['%'.$this->escapeLike($normalized).'%']
        );
    }

    /**
     * @param  Builder<Opportunity>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = [
            'id', 'slug', 'name', 'amount', 'score', 'contact_id', 'status_id',
            'user_id', 'currency_id', 'expected_close_date', 'closed_at', 'created_at', 'updated_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('opportunities.id');

            return;
        }

        $query->orderBy('opportunities.'.$column, $direction);
    }
}
