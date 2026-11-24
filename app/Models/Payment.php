<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Concerns\VisibleThroughSale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use AppliesListFilters, SoftDeletes, VisibleThroughSale;

    public const UPDATED_AT = null;

    protected $fillable = [
        'slug',
        'invoice_id',
        'contact_id',
        'sale_id',
        'status_id',
        'payment_date',
        'amount',
        'currency_id',
        'exchange_rate',
        'payment_method_id',
        'reference',
        'notes',
        'created_by',
        'deleted_reason',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:2',
            'exchange_rate' => 'decimal:6',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function canEdit(): bool
    {
        return ! $this->status?->locksEditing();
    }

    public function canChangeStatus(): bool
    {
        return true;
    }

    public function canDelete(): bool
    {
        return true;
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Payments that lock their invoice: anything not cancelled or closed.
     *
     * @param  Builder<Payment>  $query
     */
    public function scopeBlocking(Builder $query): void
    {
        $query->whereHas('status', fn (Builder $status) => $status->live());
    }

    /**
     * @param  Builder<Payment>  $query
     */
    public function scopeApplied(Builder $query): void
    {
        $query->whereIn('payments.status_id', Status::query()->select('id')->where('code', 'PAY_APPLIED'));
    }

    /**
     * Sum of applied payments of the outer invoice, in the base currency (amount × exchange_rate).
     *
     * @return Builder<Payment>
     */
    public static function appliedBaseTotalForInvoice(): Builder
    {
        return static::query()
            ->selectRaw('COALESCE(SUM(payments.amount * payments.exchange_rate), 0)')
            ->whereColumn('payments.invoice_id', 'invoices.id')
            ->applied();
    }

    /**
     * @param  Builder<Payment>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'contact_name' => $query->whereHas(
                    'contact',
                    fn (Builder $contact) => $contact->whereLikeUnaccent(
                        'contacts.name',
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                'slug' => $query->whereLikeUnaccent(
                    'payments.slug',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'invoice_slug' => $query->whereHas(
                    'invoice',
                    fn (Builder $invoice) => $invoice->whereLikeUnaccent(
                        'invoices.slug',
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                'id', 'invoice_id', 'contact_id' => $query->where('payments.'.$column, $value),
                'user_id' => $query->whereHas(
                    'sale',
                    fn (Builder $sale) => $this->constrainExactOrIn($sale, 'sales.user_id', (string) $value)
                ),
                'status_id', 'currency_id', 'payment_method_id' => $this->constrainExactOrIn(
                    $query,
                    'payments.'.$column,
                    (string) $value
                ),
                'amount', 'exchange_rate' => $this->constrainAmountMatch(
                    $query,
                    'payments.'.$column,
                    (string) $value
                ),
                'payment_date' => $this->constrainDateOnlyRange($query, 'payments.payment_date', (string) $value),
                'created_at' => $this->constrainDateRange($query, 'payments.created_at', (string) $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Payment>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = [
            'id', 'slug', 'payment_date', 'amount', 'exchange_rate', 'status_id', 'currency_id',
            'payment_method_id', 'created_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderByDesc('payments.payment_date');

            return;
        }

        $query->orderBy('payments.'.$column, $direction)->orderByDesc('payments.id');
    }
}
