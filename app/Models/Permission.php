<?php

namespace App\Models;

use App\Enums\Language;
use Database\Factories\PermissionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Permission extends Model
{
    /** @use HasFactory<PermissionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'permission_group_id',
        'slug',
        'name',
        'name_es',
        'description',
        'description_es',
        'sort_order',
    ];

    /**
     * @param  Builder<Permission>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters, Language $language): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'group' => $query->whereLikeUnaccent(
                    $this->localizedGroupColumn($language),
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'name', 'description' => $query->whereLikeUnaccent(
                    $this->localizedPermissionColumn($language, $column),
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'sort_order' => $query->where('permissions.sort_order', $value),
                'users_count' => $query->has('users', '=', (int) $value),
                'id' => $query->where('permissions.id', $value),
                'created_at' => $query->whereDate('permissions.created_at', $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Permission>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction, Language $language): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        if ($column === 'group') {
            $query->orderBy($this->localizedGroupColumn($language), $direction);

            return;
        }

        if ($column === 'name' || $column === 'description') {
            $query->orderBy($this->localizedPermissionColumn($language, $column), $direction);

            return;
        }

        if ($column === 'users_count') {
            $query->orderBy('users_count', $direction);

            return;
        }

        $sortable = ['id', 'sort_order', 'created_at'];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('permissions.id');

            return;
        }

        $query->orderBy('permissions.'.$column, $direction);
    }

    /**
     * @return BelongsTo<PermissionGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(PermissionGroup::class, 'permission_group_id');
    }

    /**
     * @return HasMany<PermissionRoute, $this>
     */
    public function routes(): HasMany
    {
        return $this->hasMany(PermissionRoute::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return BelongsToMany<Profile, $this>
     */
    public function profiles(): BelongsToMany
    {
        return $this->belongsToMany(Profile::class);
    }

    private function localizedPermissionColumn(Language $language, string $column): string
    {
        return $language === Language::Spanish
            ? 'permissions.'.$column.'_es'
            : 'permissions.'.$column;
    }

    private function localizedGroupColumn(Language $language): string
    {
        return $language === Language::Spanish
            ? 'permission_groups.name_es'
            : 'permission_groups.name';
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
