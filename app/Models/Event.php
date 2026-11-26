<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Concerns\FiltersBySalesGoal;
use App\Concerns\VisibleToOwner;
use App\Enums\EventDirection;
use App\Enums\EventOutcome;
use App\Enums\StatusLifecycle;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Event extends Model
{
    use AppliesListFilters, FiltersBySalesGoal, SoftDeletes, VisibleToOwner;

    protected $fillable = [
        'slug',
        'contact_id',
        'name',
        'event_type_id',
        'status_id',
        'direction',
        'outcome',
        'description',
        'start_at',
        'duration_seconds',
        'end_at',
        'completed_at',
        'minutes',
        'notes',
        'location',
        'sale_id',
        'opportunity_id',
        'user_id',
        'created_by',
        'updated_by',
        'deleted_reason',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'completed_at' => 'datetime',
            'duration_seconds' => 'integer',
            'minutes' => 'integer',
            'direction' => EventDirection::class,
            'outcome' => EventOutcome::class,
        ];
    }

    public function eventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function canEdit(): bool
    {
        return ! $this->status?->locksEditing();
    }

    /**
     * A completed event keeps its status; cancelled events can still be reopened.
     */
    public function canChangeStatus(): bool
    {
        return $this->status?->status !== StatusLifecycle::Completed;
    }

    public function canDelete(): bool
    {
        return true;
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function timeLogs(): HasMany
    {
        return $this->hasMany(EventTimeLog::class);
    }

    /**
     * Events without end_at are treated as an instant. Touching edges (one ends when the other starts) do not overlap.
     *
     * @param  Builder<Event>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $startAt, ?CarbonInterface $endAt): void
    {
        $query->where(fn (Builder $overlap) => $overlap
            ->where('events.start_at', $startAt)
            ->orWhere(fn (Builder $range) => $range
                ->where('events.start_at', '<', $endAt ?? $startAt)
                ->where(fn (Builder $end) => $end
                    ->where('events.end_at', '>', $startAt)
                    ->orWhere(fn (Builder $instant) => $instant
                        ->whereNull('events.end_at')
                        ->where('events.start_at', '>', $startAt)))));
    }

    /**
     * Events still to be done: draft or active status (not completed or cancelled).
     *
     * @param  Builder<Event>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereHas(
            'status',
            fn (Builder $status) => $status->lifecycle(StatusLifecycle::Draft, StatusLifecycle::Active)
        );
    }

    /**
     * Open events starting before $asOf (`overdue`) or on that day (`today`).
     *
     * @param  Builder<Event>  $query
     */
    public function scopeAgenda(Builder $query, string $agenda, CarbonInterface $asOf): void
    {
        $query->open()->whereDate('events.start_at', $agenda === 'overdue' ? '<' : '=', $asOf->toDateString());
    }

    /**
     * @param  Builder<Event>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'name', 'slug', 'location' => $query->whereLikeUnaccent(
                    'events.'.$column,
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'id', 'sale_id', 'opportunity_id' => $query->where('events.'.$column, $value),
                'contact_id', 'event_type_id', 'status_id', 'user_id', 'direction', 'outcome' => $this->constrainExactOrIn(
                    $query,
                    'events.'.$column,
                    (string) $value
                ),
                'contact_name' => $query->whereHas(
                    'contact',
                    fn (Builder $contact) => $contact->whereLikeUnaccent(
                        'contacts.name',
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                'agenda' => $query->agenda(
                    (string) $value,
                    isset($filters['as_of']) ? Carbon::parse($filters['as_of']) : Carbon::today()
                ),
                'start_at', 'end_at', 'completed_at', 'created_at' => $this->constrainDateRange(
                    $query,
                    'events.'.$column,
                    (string) $value
                ),
                'sales_goal' => $query->countedInSalesGoal((string) $value),
                'sales_goal_payment' => $query->appliedInSalesGoalPayment((string) $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Event>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $sortable = [
            'id', 'slug', 'contact_id', 'name', 'event_type_id', 'status_id', 'direction', 'outcome', 'user_id', 'location', 'start_at',
            'duration_seconds', 'end_at', 'completed_at', 'created_at',
        ];

        if (! in_array($column, $sortable, true)) {
            $query->orderByDesc('events.start_at');

            return;
        }

        $query->orderBy('events.'.$column, $direction)->orderByDesc('events.id');
    }
}
