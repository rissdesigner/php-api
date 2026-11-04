<?php

namespace App\Models;

use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Profile extends Model
{
    public const ADMIN_SLUG = 'admin';

    /** @use HasFactory<ProfileFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'slug',
        'name',
        'description',
    ];

    public function isAdmin(): bool
    {
        return $this->slug === self::ADMIN_SLUG;
    }

    /**
     * @param  Builder<Profile>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'slug', 'name', 'description' => $query->whereLikeUnaccent(
                    'profiles.'.$column,
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'users_count' => $query->has('users', '=', (int) $value),
                'id' => $query->where('profiles.id', $value),
                'created_at' => $query->whereDate('profiles.created_at', $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Profile>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        if ($column === 'users_count') {
            $query->orderBy('users_count', $direction);

            return;
        }

        $sortable = ['id', 'slug', 'name', 'description', 'created_at'];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('profiles.id');

            return;
        }

        $query->orderBy('profiles.'.$column, $direction);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
