<?php

namespace App\Models;

use App\Enums\Language;
use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class Status extends Model
{
    use SoftDeletes;

    public const UPDATED_AT = null;

    protected $fillable = [
        'code',
        'name',
        'name_spanish',
        'order',
        'priority',
        'color',
        'type',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'priority' => 'integer',
            'type' => StatusType::class,
            'status' => StatusLifecycle::class,
        ];
    }

    public function getTable(): string
    {
        if (Schema::hasTable('statuses')) {
            return 'statuses';
        }

        return 'contact_statuses';
    }

    public function localizedName(?Language $language): string
    {
        return $language === Language::Spanish ? $this->name_spanish : $this->name;
    }

    public function isFinal(): bool
    {
        return in_array($this->status, [
            StatusLifecycle::Completed,
            StatusLifecycle::Cancel,
            StatusLifecycle::Close,
        ], true);
    }

    /**
     * Records in these lifecycles can no longer be edited, only moved to another status.
     */
    public function locksEditing(): bool
    {
        return in_array($this->status, [
            StatusLifecycle::Freeze,
            StatusLifecycle::Completed,
            StatusLifecycle::Cancel,
        ], true);
    }

    /**
     * @param  Builder<Status>  $query
     */
    public function scopeLifecycle(Builder $query, StatusLifecycle ...$lifecycles): void
    {
        $query->whereIn($this->qualifyColumn('status'), $lifecycles);
    }

    /**
     * Not cancelled or closed: a related document in these lifecycles locks the record it comes from.
     *
     * @param  Builder<Status>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->lifecycle(
            StatusLifecycle::Draft,
            StatusLifecycle::Active,
            StatusLifecycle::Freeze,
            StatusLifecycle::Completed,
        );
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'status_id');
    }
}
