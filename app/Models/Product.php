<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Enums\ProductType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use AppliesListFilters, SoftDeletes;

    protected $fillable = [
        'type',
        'name',
        'slug',
        'description',
        'currency_id',
        'price_unit',
    ];

    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'price_unit' => 'decimal:2',
        ];
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function taxes(): BelongsToMany
    {
        return $this->belongsToMany(Tax::class, 'product_taxes');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'product_tags');
    }

    /**
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name' => $query->whereLikeUnaccent(
                    'products.name',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'slug' => $query->whereLikeUnaccent(
                    'products.slug',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'type' => $this->constrainExactOrIn(
                    $query,
                    'products.type',
                    (string) $value
                ),
                'price_unit' => $this->constrainAmountMatch(
                    $query,
                    'products.price_unit',
                    (string) $value
                ),
                'currency_id' => $this->constrainExactOrIn(
                    $query,
                    'products.currency_id',
                    (string) $value
                ),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = ['id', 'type', 'name', 'slug', 'price_unit', 'currency_id', 'created_at', 'updated_at'];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('products.name');

            return;
        }

        $query->orderBy('products.'.$column, $direction)->orderBy('products.id');
    }
}
