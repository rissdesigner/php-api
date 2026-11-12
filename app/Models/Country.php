<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use Database\Factories\CountryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Country extends Model
{
    /** @use HasFactory<CountryFactory> */
    use AppliesListFilters, HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'calling_code',
        'currency_id',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function taxes(): HasMany
    {
        return $this->hasMany(Tax::class);
    }

    public function states(): HasMany
    {
        return $this->hasMany(State::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function contactPhones(): HasMany
    {
        return $this->hasMany(ContactPhone::class);
    }

    public function contactBusinesses(): HasMany
    {
        return $this->hasMany(ContactBusiness::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * @param  Builder<Country>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name' => $query->whereLikeUnaccent(
                    'countries.name',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'slug' => $query->whereLikeUnaccent(
                    'countries.slug',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'calling_code' => $query->whereLikeUnaccent(
                    'countries.calling_code',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'currency_id' => $this->constrainExactOrIn(
                    $query,
                    'countries.currency_id',
                    (string) $value
                ),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Country>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = ['id', 'slug', 'name', 'calling_code', 'currency_id', 'created_at', 'updated_at'];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('countries.name');

            return;
        }

        $query->orderBy('countries.'.$column, $direction)->orderBy('countries.id');
    }
}
