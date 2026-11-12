<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use Database\Factories\StateFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class State extends Model
{
    /** @use HasFactory<StateFactory> */
    use AppliesListFilters, HasFactory, SoftDeletes;

    protected $fillable = [
        'country_id',
        'name',
        'slug',
    ];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /**
     * @param  Builder<State>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name' => $query->whereLikeUnaccent(
                    'states.name',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'slug' => $query->whereLikeUnaccent(
                    'states.slug',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'country_id' => $this->constrainExactOrIn(
                    $query,
                    'states.country_id',
                    (string) $value
                ),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<State>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = ['id', 'slug', 'name', 'country_id', 'created_at', 'updated_at'];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('states.name');

            return;
        }

        $query->orderBy('states.'.$column, $direction)->orderBy('states.id');
    }
}
