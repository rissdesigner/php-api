<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Currency extends Model
{
    use AppliesListFilters;

    public $timestamps = false;

    protected $fillable = [
        'slug',
        'name',
        'rate',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:6',
        ];
    }

    public function countries(): HasMany
    {
        return $this->hasMany(Country::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @param  Builder<Currency>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name' => $query->whereLikeUnaccent(
                    'currencies.name',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'slug' => $query->whereLikeUnaccent(
                    'currencies.slug',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Currency>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = ['id', 'slug', 'name', 'rate'];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('currencies.name');

            return;
        }

        $query->orderBy('currencies.'.$column, $direction)->orderBy('currencies.id');
    }
}
