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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quote extends Model
{
    use AppliesListFilters, FiltersBySalesGoal, HasLockFlags, SoftDeletes, VisibleThroughSale;

    protected $fillable = [
        'slug',
        'sale_id',
        'contact_id',
        'parent_quote_id',
        'expiration_date',
        'status_id',
        'currency_id',
        'exchange_rate',
        'subtotal',
        'discount',
        'tax',
        'total',
        'notes',
        'created_by',
        'deleted_reason',
    ];

    protected function casts(): array
    {
        return [
            'expiration_date' => 'date',
            'exchange_rate' => 'decimal:6',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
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

    public function parentQuote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'parent_quote_id');
    }

    public function childQuotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'parent_quote_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('position');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function hasBlockingInvoice(): bool
    {
        return $this->preloadedExists('has_blocking_invoice', fn () => $this->invoices()->blocking()->exists());
    }

    public function canEdit(): bool
    {
        return ! $this->status?->locksEditing() && ! $this->hasBlockingInvoice();
    }

    public function canChangeStatus(): bool
    {
        return ! $this->hasBlockingInvoice();
    }

    public function canDelete(): bool
    {
        return ! in_array($this->status?->status, [StatusLifecycle::Freeze, StatusLifecycle::Completed], true)
            && ! $this->hasBlockingInvoice();
    }

    /**
     * @param  Builder<Quote>  $query
     */
    public function scopeWithLockFlags(Builder $query): void
    {
        $query->withExists(['invoices as has_blocking_invoice' => fn (Builder $invoices) => $invoices->blocking()]);
    }

    /**
     * Quotes that lock their opportunity: anything not cancelled or closed.
     *
     * @param  Builder<Quote>  $query
     */
    public function scopeBlocking(Builder $query): void
    {
        $query->whereHas('status', fn (Builder $status) => $status->live());
    }

    /**
     * Quotes still awaiting an answer: draft, active or frozen status (not accepted, rejected, expired or cancelled).
     *
     * @param  Builder<Quote>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereHas(
            'status',
            fn (Builder $status) => $status->lifecycle(StatusLifecycle::Draft, StatusLifecycle::Active, StatusLifecycle::Freeze)
        );
    }

    /**
     * @param  Builder<Quote>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'slug' => $query->whereLikeUnaccent(
                    'quotes.slug',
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
                'parent_quote_slug' => $query->whereHas(
                    'parentQuote',
                    fn (Builder $parent) => $parent->whereLikeUnaccent(
                        $parent->qualifyColumn('slug'),
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                'subtotal', 'discount', 'tax', 'total' => $this->constrainAmountMatch(
                    $query,
                    'quotes.'.$column,
                    (string) $value
                ),
                'contact_id', 'sale_id', 'parent_quote_id' => $query->where(
                    'quotes.'.$column,
                    $value
                ),
                'status_id', 'currency_id', 'created_by' => $this->constrainExactOrIn(
                    $query,
                    'quotes.'.$column,
                    (string) $value
                ),
                'id' => $query->where('quotes.id', $value),
                'user_id' => $query->whereHas(
                    'sale',
                    fn (Builder $sale) => $this->constrainExactOrIn($sale, 'sales.user_id', (string) $value)
                ),
                'open' => $query->when(filter_var($value, FILTER_VALIDATE_BOOLEAN), fn (Builder $open) => $open->open()),
                'expiration_date' => $this->constrainDateOnlyRange(
                    $query,
                    'quotes.expiration_date',
                    (string) $value
                ),
                'created_at', 'updated_at' => $this->constrainDateRange(
                    $query,
                    'quotes.'.$column,
                    (string) $value
                ),
                'sales_goal' => $query->countedInSalesGoal((string) $value),
                'sales_goal_payment' => $query->appliedInSalesGoalPayment((string) $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Quote>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = [
            'id', 'slug', 'contact_id', 'sale_id', 'status_id', 'currency_id', 'expiration_date',
            'subtotal', 'discount', 'tax', 'total', 'created_at', 'updated_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('quotes.id');

            return;
        }

        $query->orderBy('quotes.'.$column, $direction);
    }
}
