<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContactOrigin extends Model
{
    use AppliesListFilters, HasLocalizedName, SoftDeletes;

    public const UPDATED_AT = null;

    protected $fillable = [
        'code',
        'name',
        'name_spanish',
    ];

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * @param  Builder<ContactOrigin>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'code' => $query->whereLikeUnaccent(
                    'contact_origins.code',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'name' => $query->whereLikeUnaccent(
                    'contact_origins.name',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'name_spanish' => $query->whereLikeUnaccent(
                    'contact_origins.name_spanish',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<ContactOrigin>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = ['id', 'code', 'name', 'name_spanish', 'created_at'];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('contact_origins.name');

            return;
        }

        $query->orderBy('contact_origins.'.$column, $direction)->orderBy('contact_origins.id');
    }
}
