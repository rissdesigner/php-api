<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContactBusiness extends Model
{
    use AppliesListFilters, SoftDeletes;

    public const UPDATED_AT = null;

    protected $fillable = [
        'slug',
        'name',
        'country_id',
        'type',
    ];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * @param  Builder<ContactBusiness>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name' => $query->whereLikeUnaccent(
                    'contact_businesses.name',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'slug' => $query->whereLikeUnaccent(
                    'contact_businesses.slug',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'type' => $this->constrainExactOrIn($query, 'contact_businesses.type', (string) $value),
                'country_id' => $this->constrainExactOrIn($query, 'contact_businesses.country_id', (string) $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<ContactBusiness>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = ['id', 'slug', 'name', 'type', 'country_id', 'created_at'];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('contact_businesses.name');

            return;
        }

        $query->orderBy('contact_businesses.'.$column, $direction)->orderBy('contact_businesses.id');
    }
}
