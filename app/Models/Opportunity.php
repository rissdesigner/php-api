<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Concerns\FiltersBySalesGoal;
use App\Concerns\HasLockFlags;
use App\Concerns\VisibleThroughSale;
use App\Enums\StatusLifecycle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Opportunity extends Model
{
    use AppliesListFilters, FiltersBySalesGoal, HasLockFlags, SoftDeletes, VisibleThroughSale;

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

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'sale_id', 'sale_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'sale_id', 'sale_id');
    }

    /**
     * Quotes or invoices of its sale that are not cancelled or closed.
     */
    public function hasBlockingDocument(): bool
    {
        return $this->preloadedExists('has_blocking_quote', fn () => $this->quotes()->blocking()->exists())
            || $this->preloadedExists('has_blocking_sale_invoice', fn () => $this->invoices()->blocking()->exists());
    }

    /**
     * Invoices that come from one of its quotes; they lock the status (won) of the opportunity.
     */
    public function hasBlockingInvoice(): bool
    {
        return $this->preloadedExists(
            'has_blocking_invoice',
            fn () => $this->invoices()->whereNotNull('quote_id')->blocking()->exists()
        );
    }

    public function canEdit(): bool
    {
        return ! $this->status?->locksEditing() && ! $this->hasBlockingDocument();
    }

    public function canChangeStatus(): bool
    {
        return ! $this->hasBlockingInvoice();
    }

    public function canDelete(): bool
    {
        return $this->status?->status !== StatusLifecycle::Completed && ! $this->hasBlockingDocument();
    }

    /**
     * @param  Builder<Opportunity>  $query
     */
    public function scopeWithLockFlags(Builder $query): void
    {
        $query->withExists([
            'quotes as has_blocking_quote' => fn (Builder $quotes) => $quotes->blocking(),
            'invoices as has_blocking_sale_invoice' => fn (Builder $invoices) => $invoices->blocking(),
            'invoices as has_blocking_invoice' => fn (Builder $invoices) => $invoices->whereNotNull('quote_id')->blocking(),
        ]);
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
                'name', 'slug' => $query->whereLikeUnaccent(
                    'opportunities.'.$column,
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'sale_slug' => $query->whereHas(
                    'sale',
                    fn (Builder $sale) => $sale->whereLikeUnaccent(
                        'sales.slug',
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                'contact_name' => $query->whereHas(
                    'contact',
                    fn (Builder $contact) => $contact->whereLikeUnaccent(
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

        $query->whereLike('opportunities.amount', '%'.$this->escapeLike($normalized).'%');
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
