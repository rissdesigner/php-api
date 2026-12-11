<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Language;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'login',
        'role',
        'email',
        'password',
        'last_login',
        'address_id',
        'company_id',
        'light_mode',
        'notes',
        'email_signature',
        'language',
        'job_title',
        'image_profile',
        'updated_by',
        'deleted_reason',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login' => 'datetime',
            'password' => 'hashed',
            'light_mode' => 'boolean',
            'language' => Language::class,
        ];
    }

    /**
     * Relations UserListResource reads, as in GET /users.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithListData(Builder $query): void
    {
        $query->with(['address.country', 'address.state', 'company:id,name']);
    }

    /**
     * @param  Builder<User>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'login', 'role', 'company_id' => $this->constrainExactOrIn($query, 'users.'.$column, (string) $value),
                'name', 'email', 'job_title' => $query->whereLikeUnaccent(
                    'users.'.$column,
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'address_name' => $this->constrainByAddressName($query, (string) $value),
                'id' => $query->where('users.id', $value),
                'light_mode' => $query->where('users.light_mode', filter_var($value, FILTER_VALIDATE_BOOLEAN)),
                'language' => $query->where('users.language', $value),
                'email_verified_at', 'last_login' => $this->constrainDateRange($query, 'users.'.$column, (string) $value),
                'created_at', 'updated_at' => $query->whereDate('users.'.$column, $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<User>  $query
     */
    private function constrainExactOrIn(Builder $query, string $column, string $value): void
    {
        $values = $this->csvValues($value);

        if ($values === []) {
            return;
        }

        if (count($values) === 1) {
            $query->where($column, $values[0]);

            return;
        }

        $query->whereIn($column, $values);
    }

    /**
     * @param  Builder<User>  $query
     */
    private function constrainDateRange(Builder $query, string $column, string $value): void
    {
        $dates = $this->csvValues($value);

        if ($dates === []) {
            return;
        }

        $query->whereBetween($column, [
            $dates[0].' 00:00:00',
            ($dates[1] ?? $dates[0]).' 23:59:59',
        ]);
    }

    /**
     * @return list<string>
     */
    private function csvValues(string $value): array
    {
        return array_values(array_filter(
            array_map(trim(...), explode(',', $value)),
            fn (string $part): bool => $part !== ''
        ));
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        if ($column === 'address_name') {
            $this->joinAddressNameSort($query);
            $query->orderBy('countries.name', $direction)
                ->orderBy('states.name', $direction)
                ->orderBy('addresses.city', $direction)
                ->orderBy('addresses.line_1', $direction);

            return;
        }

        $sortable = [
            'id', 'name', 'login', 'role', 'email', 'email_verified_at',
            'last_login', 'light_mode', 'language', 'job_title', 'company_id', 'created_at', 'updated_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('users.id');

            return;
        }

        $query->orderBy('users.'.$column, $direction);
    }

    /**
     * @param  Builder<User>  $query
     */
    private function constrainByAddressName(Builder $query, string $value): void
    {
        $like = '%'.$this->escapeLike($value).'%';

        $query->whereHas('address', function (Builder $address) use ($like): void {
            $address->where(function (Builder $nested) use ($like): void {
                $nested->whereLikeUnaccent('city', $like)
                    ->orWhereLikeUnaccent('line_1', $like)
                    ->orWhereHas('country', fn (Builder $country) => $country->whereLikeUnaccent('name', $like))
                    ->orWhereHas('state', fn (Builder $state) => $state->whereLikeUnaccent('name', $like));
            });
        });
    }

    /**
     * @param  Builder<User>  $query
     */
    private function joinAddressNameSort(Builder $query): void
    {
        $query->leftJoin('addresses', function ($join): void {
            $join->on('users.address_id', '=', 'addresses.id')
                ->whereNull('addresses.deleted_at');
        })
            ->leftJoin('countries', function ($join): void {
                $join->on('addresses.country_id', '=', 'countries.id')
                    ->whereNull('countries.deleted_at');
            })
            ->leftJoin('states', function ($join): void {
                $join->on('addresses.state_id', '=', 'states.id')
                    ->whereNull('states.deleted_at');
            })
            ->select('users.*');
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'updated_by');
    }

    public function profiles(): BelongsToMany
    {
        return $this->belongsToMany(Profile::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function hasPermission(string $slug): bool
    {
        if ($this->permissions()->where('permissions.slug', $slug)->exists()) {
            return true;
        }

        return $this->profiles()
            ->whereHas('permissions', fn ($query) => $query->where('permissions.slug', $slug))
            ->exists();
    }

    /**
     * @return list<string>
     */
    public function effectivePermissionSlugs(): array
    {
        $this->loadMissing(['permissions', 'profiles.permissions']);

        return $this->permissions
            ->pluck('slug')
            ->merge($this->profiles->flatMap(fn (Profile $profile) => $profile->permissions->pluck('slug')))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(UserLog::class);
    }
}
