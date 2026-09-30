<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Enums\DiscountType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quote extends Model
{
    use AppliesListFilters, SoftDeletes;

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
        'discount_type',
        'tax',
        'total',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'expiration_date' => 'date',
            'exchange_rate' => 'decimal:6',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'discount_type' => DiscountType::class,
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

    /**
     * @param  Builder<Quote>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'slug' => $query->whereLike(
                    'quotes.slug',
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
                'parent_quote_slug' => $query->whereHas(
                    'parentQuote',
                    fn (Builder $parent) => $parent->whereLike(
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

    /**
     * @param  Builder<Quote>  $query
     */
    private function constrainAmountMatch(Builder $query, string $column, string $value): void
    {
        $normalized = preg_replace('/[^\d.]/', '', $value) ?? '';
        $normalized = rtrim($normalized, '.');

        if ($normalized === '') {
            return;
        }

        $query->whereRaw(
            'CAST('.$column.' AS CHAR) LIKE ?',
            ['%'.$this->escapeLike($normalized).'%']
        );
    }
}
