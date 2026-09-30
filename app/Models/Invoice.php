<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Enums\DiscountType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use AppliesListFilters, SoftDeletes;

    protected $fillable = [
        'slug',
        'sale_id',
        'contact_id',
        'quote_id',
        'invoice_date',
        'due_date',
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
            'invoice_date' => 'date',
            'due_date' => 'date',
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

    /**
     * @param  Builder<Invoice>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'slug' => $query->whereLike(
                    'invoices.slug',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'contact_id', 'status_id', 'currency_id', 'sale_id', 'quote_id' => $query->where(
                    'invoices.'.$column,
                    $value
                ),
                'id' => $query->where('invoices.id', $value),
                'invoice_date', 'due_date' => $query->whereDate('invoices.'.$column, $value),
                'created_at', 'updated_at' => $this->constrainDateRange(
                    $query,
                    'invoices.'.$column,
                    (string) $value
                ),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = [
            'id', 'slug', 'contact_id', 'status_id', 'currency_id', 'invoice_date', 'due_date',
            'subtotal', 'tax', 'total', 'created_at', 'updated_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('invoices.id');

            return;
        }

        $query->orderBy('invoices.'.$column, $direction);
    }
}
