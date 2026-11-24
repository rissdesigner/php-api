<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Concerns\FiltersBySalesGoal;
use App\Concerns\HasLockFlags;
use App\Concerns\VisibleThroughSale;
use App\Enums\StatusLifecycle;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    use AppliesListFilters, FiltersBySalesGoal, HasLockFlags, SoftDeletes, VisibleThroughSale;

    /**
     * Receivable buckets in display order. Each one is [min, max] days past due_date, inclusive;
     * a null max has no limit. `current` (not due yet or without due_date) has no range.
     */
    public const RECEIVABLE_BUCKETS = [
        'current' => null,
        '1_30' => [1, 30],
        '31_60' => [31, 60],
        '61_90' => [61, 90],
        '90_plus' => [91, null],
    ];

    protected $fillable = [
        'slug',
        'sale_id',
        'contact_id',
        'quote_id',
        'invoice_date',
        'due_date',
        'paid_at',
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
            'invoice_date' => 'date',
            'due_date' => 'date',
            'paid_at' => 'datetime',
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

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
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
        return $this->hasMany(InvoiceItem::class)->orderBy('position');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(InvoiceAttachment::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function hasBlockingPayment(): bool
    {
        return $this->preloadedExists('has_blocking_payment', fn () => $this->payments()->blocking()->exists());
    }

    public function canEdit(): bool
    {
        return ! $this->status?->locksEditing() && ! $this->hasBlockingPayment();
    }

    public function canChangeStatus(): bool
    {
        return ! $this->hasBlockingPayment();
    }

    public function canDelete(): bool
    {
        return ! in_array($this->status?->status, [StatusLifecycle::Freeze, StatusLifecycle::Completed], true)
            && ! $this->hasBlockingPayment();
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopeWithLockFlags(Builder $query): void
    {
        $query->withExists(['payments as has_blocking_payment' => fn (Builder $payments) => $payments->blocking()]);
    }

    /**
     * Adds `paid_base` (applied payments in base currency) so listing balances does not query per row.
     *
     * @param  Builder<Invoice>  $query
     */
    public function scopeWithPaidAmount(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('invoices.*');
        }

        $query->addSelect(['paid_base' => Payment::appliedBaseTotalForInvoice()]);
    }

    public function paidAmount(): string
    {
        $base = $this->attributes['paid_base'] ?? Payment::query()
            ->where('invoice_id', $this->id)
            ->applied()
            ->sum(DB::raw('payments.amount * payments.exchange_rate'));

        return $this->toInvoiceCurrency($base);
    }

    public function balance(): string
    {
        return bcsub((string) $this->total, $this->paidAmount(), 2);
    }

    /**
     * Converts an amount in base currency (amount × exchange_rate) to this invoice's currency.
     */
    public function toInvoiceCurrency(mixed $baseAmount): string
    {
        $base = number_format((float) $baseAmount, 6, '.', '');

        return number_format(round((float) bcdiv($base, (string) $this->exchange_rate, 6), 2), 2, '.', '');
    }

    /**
     * Invoices that lock their quote and opportunity: anything not cancelled or closed.
     *
     * @param  Builder<Invoice>  $query
     */
    public function scopeBlocking(Builder $query): void
    {
        $query->whereHas('status', fn (Builder $status) => $status->live());
    }

    /**
     * Invoices with a balance that are not cancelled, in the bucket of days past due_date as of $asOf.
     * Besides the buckets, `all` takes every bucket and `overdue` every bucket but `current`.
     *
     * @param  Builder<Invoice>  $query
     */
    public function scopeReceivable(Builder $query, string $bucket, CarbonInterface $asOf): void
    {
        $query->whereNotIn('invoices.status_id', Status::query()->select('id')->where('code', 'INV_CANCELLED'))
            // balance() rounds to cents, so less than half a cent pending counts as paid.
            ->where(Payment::appliedBaseTotalForInvoice(), '<', DB::raw('(invoices.total - 0.005) * invoices.exchange_rate'));

        if ($bucket === 'all') {
            return;
        }

        if ($bucket === 'current') {
            $query->where(fn (Builder $due) => $due->whereNull('invoices.due_date')
                ->orWhereDate('invoices.due_date', '>=', $asOf->toDateString()));

            return;
        }

        [$minDays, $maxDays] = $bucket === 'overdue' ? [1, null] : self::RECEIVABLE_BUCKETS[$bucket];

        $query->whereDate('invoices.due_date', '<=', $asOf->copy()->subDays($minDays)->toDateString())
            ->when($maxDays !== null, fn (Builder $due) => $due->whereDate(
                'invoices.due_date',
                '>=',
                $asOf->copy()->subDays($maxDays)->toDateString()
            ));
    }

    /**
     * @param  Builder<Invoice>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'slug' => $query->whereLikeUnaccent(
                    'invoices.slug',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'contact_name' => $query->whereHas(
                    'contact',
                    fn (Builder $contact) => $contact->whereLikeUnaccent(
                        'contacts.name',
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                'sale_slug' => $query->whereHas(
                    'sale',
                    fn (Builder $sale) => $sale->whereLikeUnaccent(
                        'sales.slug',
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                'quote_slug' => $query->whereHas(
                    'quote',
                    fn (Builder $quote) => $quote->whereLikeUnaccent(
                        'quotes.slug',
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                'subtotal', 'discount', 'tax', 'total' => $this->constrainAmountMatch(
                    $query,
                    'invoices.'.$column,
                    (string) $value
                ),
                'contact_id', 'sale_id', 'quote_id' => $query->where(
                    'invoices.'.$column,
                    $value
                ),
                'status_id', 'currency_id', 'created_by' => $this->constrainExactOrIn(
                    $query,
                    'invoices.'.$column,
                    (string) $value
                ),
                'id' => $query->where('invoices.id', $value),
                'user_id' => $query->whereHas(
                    'sale',
                    fn (Builder $sale) => $this->constrainExactOrIn($sale, 'sales.user_id', (string) $value)
                ),
                'pending' => $this->constrainPending($query, filter_var($value, FILTER_VALIDATE_BOOLEAN)),
                'receivable' => $query->receivable(
                    (string) $value,
                    isset($filters['as_of']) ? Carbon::parse($filters['as_of']) : Carbon::today()
                ),
                'invoice_date', 'due_date' => $this->constrainDateOnlyRange(
                    $query,
                    'invoices.'.$column,
                    (string) $value
                ),
                'created_at', 'updated_at' => $this->constrainDateRange(
                    $query,
                    'invoices.'.$column,
                    (string) $value
                ),
                'paid_at' => $this->constrainDateRange($query, 'invoices.paid_at', (string) $value),
                'sales_goal' => $query->countedInSalesGoal((string) $value),
                'sales_goal_payment' => $query->appliedInSalesGoalPayment((string) $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    private function constrainPending(Builder $query, bool $pending): void
    {
        if (! $pending) {
            return;
        }

        $query->whereHas('status', fn (Builder $status) => $status->whereNotIn('code', ['INV_PAID', 'INV_CANCELLED']))
            ->where(
                Payment::appliedBaseTotalForInvoice(),
                '<',
                DB::raw('(invoices.total - 0.01) * invoices.exchange_rate')
            );
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = [
            'id', 'slug', 'contact_id', 'status_id', 'currency_id', 'invoice_date', 'due_date',
            'subtotal', 'discount', 'tax', 'total', 'created_at', 'updated_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('invoices.id');

            return;
        }

        $query->orderBy('invoices.'.$column, $direction);
    }
}
