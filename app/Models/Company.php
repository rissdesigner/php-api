<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use AppliesListFilters, HasFactory, SoftDeletes;

    protected $fillable = [
        'slug',
        'name',
        'legal_name',
        'tax_id',
        'contact_business_id',
        'phone',
        'email',
        'contact_name',
        'image',
        'bank_name',
        'bank_account',
        'bank_clabe',
        'address_id',
        'description',
    ];

    public function contactBusiness(): BelongsTo
    {
        return $this->belongsTo(ContactBusiness::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @param  Builder<Company>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'slug', 'name', 'legal_name', 'tax_id', 'phone', 'email', 'contact_name' => $query->whereLikeUnaccent(
                    'companies.'.$column,
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'id', 'contact_business_id' => $this->constrainExactOrIn($query, 'companies.'.$column, (string) $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Company>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = [
            'id', 'slug', 'name', 'legal_name', 'tax_id', 'contact_business_id', 'phone', 'email',
            'contact_name', 'created_at', 'updated_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('companies.name');

            return;
        }

        $query->orderBy('companies.'.$column, $direction)->orderBy('companies.id');
    }
}
