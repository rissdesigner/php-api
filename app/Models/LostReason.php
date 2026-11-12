<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LostReason extends Model
{
    use AppliesListFilters, HasLocalizedName, SoftDeletes;

    public const UPDATED_AT = null;

    protected $fillable = [
        'slug',
        'name',
        'name_spanish',
    ];

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    /**
     * @param  Builder<LostReason>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name' => $query->whereLikeUnaccent(
                    'lost_reasons.name',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'name_spanish' => $query->whereLikeUnaccent(
                    'lost_reasons.name_spanish',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'slug' => $query->whereLikeUnaccent(
                    'lost_reasons.slug',
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<LostReason>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = ['id', 'slug', 'name', 'name_spanish', 'created_at'];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('lost_reasons.name');

            return;
        }

        $query->orderBy('lost_reasons.'.$column, $direction)->orderBy('lost_reasons.id');
    }
}
