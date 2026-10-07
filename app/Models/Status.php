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
     * @param  Builder<Status>  $query
     */
    public function scopeLifecycle(Builder $query, StatusLifecycle ...$lifecycles): void
    {
        $query->whereIn($this->qualifyColumn('status'), $lifecycles);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'status_id');
    }
}
