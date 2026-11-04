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
                default => null,
            };
        }
    }
}
