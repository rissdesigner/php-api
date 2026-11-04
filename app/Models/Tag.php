<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Concerns\HasLocalizedName;
use App\Enums\TagType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tag extends Model
{
    use AppliesListFilters, HasLocalizedName, SoftDeletes;

    public const UPDATED_AT = null;

    protected $fillable = [
        'name',
        'name_spanish',
        'type',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => TagType::class,
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'contact_tags');
    }

    public function opportunities(): BelongsToMany
    {
        return $this->belongsToMany(Opportunity::class, 'opportunity_tags');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_tags');
    }

    /**
     * @param  Builder<Tag>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name' => $query->where(function (Builder $inner) use ($value): void {
                    $pattern = '%'.$this->escapeLike((string) $value).'%';
                    $inner->whereLikeUnaccent('tags.name', $pattern)
                        ->orWhereLikeUnaccent('tags.name_spanish', $pattern);
                }),
                'type' => $query->where('tags.type', $value),
                default => null,
            };
        }
    }
}
