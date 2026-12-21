<?php

namespace App\Models;

use App\Concerns\FiltersBySalesGoal;
use App\Concerns\HasLockFlags;
use App\Concerns\VisibleToOwner;
use App\Enums\ContactMethod;
use App\Enums\Language;
use App\Enums\StatusLifecycle;
use Closure;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use FiltersBySalesGoal, HasFactory, HasLockFlags, SoftDeletes, VisibleToOwner;

    protected $fillable = [
        'slug',
        'name',
        'type',
        'email',
        'job_title',
        'tax_id',
        'description',
        'client_at',
        'user_id',
        'created_by',
        'company_contact_id',
        'country_id',
        'contact_business_id',
        'status_id',
        'currency_id',
        'contact_origin_id',
        'score',
        'image_profile',
        'notes',
        'language',
        'contact_method',
        'updated_by',
        'deleted_reason',
    ];

    protected function casts(): array
    {
        return [
            'client_at' => 'datetime',
            'score' => 'integer',
            'language' => Language::class,
            'contact_method' => ContactMethod::class,
        ];
    }

    /**
     * @param  Builder<Contact>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name', 'slug', 'email', 'job_title', 'tax_id', 'description' => $query->whereLikeUnaccent(
                    'contacts.'.$column,
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'user_login' => $query->whereHas(
                    'user',
                    fn (Builder $user) => $user->whereLikeUnaccent('login', '%'.$this->escapeLike((string) $value).'%')
                ),
                'user_name' => $query->whereHas(
                    'user',
                    fn (Builder $user) => $user->whereLikeUnaccent('name', '%'.$this->escapeLike((string) $value).'%')
                ),
                'type', 'language', 'contact_method', 'contact_business_id', 'status_id', 'score', 'user_id' => $this->constrainExactOrIn(
                    $query,
                    'contacts.'.$column,
                    (string) $value
                ),
                'client_type' => $this->constrainClientType($query, (string) $value),
                'company_contact_id', 'country_id', 'updated_by' => $query->where('contacts.'.$column, $value),
                'id' => $this->constrainByRefId($query, (string) $value),
                'client_at', 'created_at', 'updated_at' => $this->constrainDateRange($query, 'contacts.'.$column, (string) $value),
                'address_name' => $this->constrainByAddressName($query, (string) $value),
                'phone' => $this->constrainByPhone($query, (string) $value),
                'company_name' => $this->constrainByCompanyName($query, (string) $value),
                'sales_goal' => $query->countedInSalesGoal((string) $value),
                'sales_goal_payment' => $query->appliedInSalesGoalPayment((string) $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Contact>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        if (in_array($column, ['user_login', 'user_name'], true)) {
            $this->orderByRelatedUser($query, $column === 'user_login' ? 'login' : 'name', $direction);

            return;
        }

        if ($column === 'company_name') {
            $this->orderByRelatedCompany($query, $direction);

            return;
        }

        // Alphabetical order of client_type: 'client' (has client_at) before 'prospect'.
        if ($column === 'client_type') {
            $query->orderByRaw('contacts.client_at IS NULL '.$direction);

            return;
        }

        if ($column === 'address_name') {
            $this->joinAddressNameSort($query);
            $query->orderBy('countries.name', $direction)
                ->orderBy('states.name', $direction)
                ->orderBy('addresses.city', $direction)
                ->orderBy('addresses.line_1', $direction);

            return;
        }

        if ($column === 'phone') {
            $this->joinPhoneSort($query);
            $query->orderBy('countries.calling_code', $direction)
                ->orderBy('contact_phones.phone', $direction);

            return;
        }

        $sortable = [
            'id', 'slug', 'name', 'type', 'email', 'job_title', 'tax_id', 'description',
            'client_at', 'user_id', 'company_contact_id', 'country_id', 'contact_business_id',
            'status_id', 'currency_id', 'contact_origin_id', 'score', 'language', 'contact_method', 'updated_by', 'created_at', 'updated_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderBy('contacts.id');

            return;
        }

        $query->orderBy('contacts.'.$column, $direction);
    }

    /**
     * @param  Builder<Contact>  $query
     */
    private function constrainClientType(Builder $query, string $value): void
    {
        $values = array_map(
            static fn (string $part): string => strtolower($part),
            $this->csvValues($value),
        );

        if ($values === []) {
            return;
        }

        $hasProspect = in_array('prospect', $values, true);
        $hasClient = in_array('client', $values, true);

        if ($hasProspect && $hasClient) {
            return;
        }

        if ($hasProspect) {
            $query->whereNull('contacts.client_at');

            return;
        }

        if ($hasClient) {
            $query->whereNotNull('contacts.client_at');
        }
    }

    /**
     * @param  Builder<Contact>  $query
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
     * @param  Builder<Contact>  $query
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
     * @param  Builder<Contact>  $query
     */
    private function constrainByRefId(Builder $query, string $value): void
    {
        if (! preg_match('/^(?:con-)?(\d+)$/i', trim($value), $matches)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('contacts.id', (int) $matches[1]);
    }

    /**
     * @param  Builder<Contact>  $query
     */
    private function constrainByAddressName(Builder $query, string $value): void
    {
        $like = '%'.$this->escapeLike($value).'%';

        $query->whereHas('mainAddress', function (Builder $address) use ($like): void {
            $address->where(function (Builder $nested) use ($like): void {
                $nested->whereLikeUnaccent('city', $like)
                    ->orWhereLikeUnaccent('line_1', $like)
                    ->orWhereHas('country', fn (Builder $country) => $country->whereLikeUnaccent('name', $like))
                    ->orWhereHas('state', fn (Builder $state) => $state->whereLikeUnaccent('name', $like));
            });
        });
    }

    /**
     * @param  Builder<Contact>  $query
     */
    private function constrainByPhone(Builder $query, string $value): void
    {
        $like = '%'.$this->escapeLike($value).'%';

        $query->whereHas('mainPhone', function (Builder $phone) use ($like): void {
            $phone->where(function (Builder $nested) use ($like): void {
                $nested->whereLikeUnaccent('phone', $like)
                    ->orWhereHas('country', fn (Builder $country) => $country->whereLikeUnaccent('calling_code', $like));
            });
        });
    }

    /**
     * @param  Builder<Contact>  $query
     */
    private function constrainByCompanyName(Builder $query, string $value): void
    {
        $query->whereHas(
            'companyContact',
            fn (Builder $company) => $company->whereLikeUnaccent('name', '%'.$this->escapeLike($value).'%')
        );
    }

    /**
     * @param  Builder<Contact>  $query
     */
    private function orderByRelatedUser(Builder $query, string $userColumn, string $direction): void
    {
        $query->orderBy(
            User::query()->select($userColumn)->whereColumn('users.id', 'contacts.user_id'),
            $direction
        );
    }

    /**
     * @param  Builder<Contact>  $query
     */
    private function orderByRelatedCompany(Builder $query, string $direction): void
    {
        $query->orderBy(
            self::query()
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->from('contacts as company_contacts')
                ->select('company_contacts.name')
                ->whereColumn('company_contacts.id', 'contacts.company_contact_id')
                ->whereNull('company_contacts.deleted_at'),
            $direction
        );
    }

    /**
     * @param  Builder<Contact>  $query
     */
    private function joinAddressNameSort(Builder $query): void
    {
        $query->leftJoin('contact_address', function ($join): void {
            $join->on('contacts.id', '=', 'contact_address.contact_id')
                ->where('contact_address.main', true)
                ->whereNull('contact_address.deleted_at');
        })
            ->leftJoin('addresses', function ($join): void {
                $join->on('contact_address.address_id', '=', 'addresses.id')
                    ->whereNull('addresses.deleted_at');
            })
            ->leftJoin('countries', function ($join): void {
                $join->on('addresses.country_id', '=', 'countries.id')
                    ->whereNull('countries.deleted_at');
            })
            ->leftJoin('states', function ($join): void {
                $join->on('addresses.state_id', '=', 'states.id')
                    ->whereNull('states.deleted_at');
            });

        $this->selectOnlyContactColumns($query);
    }

    /**
     * @param  Builder<Contact>  $query
     */
    private function joinPhoneSort(Builder $query): void
    {
        $query->leftJoin('contact_phones', function ($join): void {
            $join->on('contacts.id', '=', 'contact_phones.contact_id')
                ->where('contact_phones.main', true)
                ->whereNull('contact_phones.deleted_at');
        })
            ->leftJoin('countries', function ($join): void {
                $join->on('contact_phones.country_id', '=', 'countries.id')
                    ->whereNull('countries.deleted_at');
            });

        $this->selectOnlyContactColumns($query);
    }

    /**
     * Keeps the joined tables of a sort from overwriting the contact's columns. Only when nothing is selected
     * yet: selecting contacts.* again would drop the counts and lock flags of withListData().
     *
     * @param  Builder<Contact>  $query
     */
    private function selectOnlyContactColumns(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('contacts.*');
        }
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(ContactBusiness::class, 'contact_business_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'status_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function contactOrigin(): BelongsTo
    {
        return $this->belongsTo(ContactOrigin::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'contact_tags')->orderBy('tags.name');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * A contact that became a client through an invoice keeps the client status.
     */
    public function isRegisteredClient(): bool
    {
        return $this->client_at !== null && $this->status?->code === 'CN_CLIENT';
    }

    /**
     * Opportunities, quotes or invoices still in progress (draft, active or frozen).
     */
    public function hasActiveDocuments(): bool
    {
        return $this->preloadedExists('has_active_opportunity', fn () => $this->opportunities()->whereHas('status', self::inProgress())->exists())
            || $this->preloadedExists('has_active_quote', fn () => $this->quotes()->whereHas('status', self::inProgress())->exists())
            || $this->preloadedExists('has_active_invoice', fn () => $this->invoices()->whereHas('status', self::inProgress())->exists());
    }

    public function canEdit(): bool
    {
        return ! $this->status?->locksEditing();
    }

    public function canChangeStatus(): bool
    {
        return ! $this->isRegisteredClient();
    }

    public function canDelete(): bool
    {
        return ! $this->hasActiveDocuments();
    }

    /**
     * @param  Builder<Contact>  $query
     */
    public function scopeWithLockFlags(Builder $query): void
    {
        $query->withExists([
            'opportunities as has_active_opportunity' => fn (Builder $opportunities) => $opportunities->whereHas('status', self::inProgress()),
            'quotes as has_active_quote' => fn (Builder $quotes) => $quotes->whereHas('status', self::inProgress()),
            'invoices as has_active_invoice' => fn (Builder $invoices) => $invoices->whereHas('status', self::inProgress()),
        ]);
    }

    /**
     * Relations, counts and lock flags of ContactListResource.
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeWithListData(Builder $query): void
    {
        $query->with([
            'user:id,name,login',
            'companyContact:id,name',
            'business',
            'status',
            'mainPhone.country',
            'mainAddress.country',
            'mainAddress.state',
            'primaryContact' => fn ($primary) => $primary->select('contacts.id', 'contacts.name', 'contacts.company_contact_id'),
        ])
            ->withCount([
                'addresses',
                'phones',
                'contacts',
                'events as pending_events_count' => fn (Builder $events) => $events->whereHas(
                    'status',
                    fn (Builder $status) => $status->lifecycle(StatusLifecycle::Draft, StatusLifecycle::Active)
                ),
            ])
            ->withLockFlags();
    }

    private static function inProgress(): Closure
    {
        return fn (Builder $status) => $status->lifecycle(StatusLifecycle::Draft, StatusLifecycle::Active, StatusLifecycle::Freeze);
    }

    public function companyContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'company_contact_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'company_contact_id');
    }

    public function primaryContact(): HasOne
    {
        return $this->hasOne(Contact::class, 'company_contact_id')->oldestOfMany();
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function phones(): HasMany
    {
        return $this->hasMany(ContactPhone::class)->orderBy('id');
    }

    public function mainPhone(): HasOne
    {
        return $this->hasOne(ContactPhone::class)->where('main', true);
    }

    public function addresses(): BelongsToMany
    {
        return $this->belongsToMany(Address::class, 'contact_address')
            ->using(ContactAddress::class)
            ->withPivot(['main'])
            ->wherePivotNull('deleted_at')
            ->orderBy('contact_address.id');
    }

    public function mainAddress(): BelongsToMany
    {
        return $this->belongsToMany(Address::class, 'contact_address')
            ->using(ContactAddress::class)
            ->withPivot(['main'])
            ->wherePivot('main', true)
            ->wherePivotNull('deleted_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ContactLog::class);
    }

    public function aiGenerations(): HasMany
    {
        return $this->hasMany(AiGeneration::class);
    }
}
