<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Concerns\HasLocalizedName;
use App\Enums\TaxType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tax extends Model
{
    use AppliesListFilters, HasLocalizedName, SoftDeletes;

    protected $fillable = [
        'slug',
        'name',
        'name_spanish',
        'description',
        'type',
        'rate',
        'country_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => TaxType::class,
            'rate' => 'decimal:4',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_taxes');
    }

    /**
     * @param  Builder<Tax>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name' => $query->whereLikeUnaccent(
                    'taxes.name',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'name_spanish' => $query->whereLikeUnaccent(
                    'taxes.name_spanish',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'slug' => $query->whereLikeUnaccent(
                    'taxes.slug',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'description' => $query->whereLikeUnaccent(
                    'taxes.description',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'type' => $this->constrainExactOrIn($query, 'taxes.type', (string) $value),
                'rate' => $this->constrainAmountMatch($query, 'taxes.rate', (string) $value),
                'country_id' => $this->constrainExactOrIn($query, 'taxes.country_id', (string) $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Tax>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = ['id', 'slug', 'name', 'name_spanish', 'type', 'rate', 'country_id', 'created_at', 'updated_at'];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('taxes.name');

            return;
        }

        $query->orderBy('taxes.'.$column, $direction)->orderBy('taxes.id');
    }
}
