<?php

namespace App\Services;

use App\Enums\EventTimeLogEndReason;
use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use App\Models\Event;
use App\Models\Opportunity;
use App\Models\Status;
use App\Models\User;
use App\Services\Concerns\GuardsLockedRecords;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventService
{
    use GuardsLockedRecords;

    public function __construct(
        private EventTimerService $timers,
        private SequenceService $sequences,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Event
    {
        $attributes = $this->attributes($data, $actor);
        $this->ensureUserIsAvailable($attributes);

        return DB::transaction(function () use ($attributes, $actor): Event {
            $event = Event::query()->create([
                ...$attributes,
                'slug' => $this->sequences->generateFolio('event'),
                'created_by' => $actor->id,
            ]);
            $this->closeTimersIfCompleted($event);

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Event $event, array $data, User $actor): Event
    {
        $this->assertEditable($event->status);
        $attributes = $this->attributes($data, $actor, $event);
        $this->ensureUserIsAvailable($attributes, $event);

        return DB::transaction(function () use ($event, $attributes): Event {
            $event->update($attributes);
            $this->closeTimersIfCompleted($event);

            return $event;
        });
    }

    /**
     * @param  array{status_id: int, completed_at?: string|null}  $data
     */
    public function updateStatus(Event $event, array $data, User $actor): Event
    {
        $this->assertStatusCanChange($event, (int) $data['status_id']);
        $status = $this->resolveStatus((int) $data['status_id']);

        return DB::transaction(function () use ($event, $data, $actor, $status): Event {
            $event->update([
                'status_id' => $status->id,
                'completed_at' => $this->completedAt($data, $status, $event),
                'updated_by' => $actor->id,
            ]);
            $this->closeTimersIfCompleted($event);

            return $event;
        });
    }

    public function destroy(Event $event, User $actor, string $reason): void
    {
        DB::transaction(function () use ($event, $actor, $reason): void {
            $this->timers->closeAll($event, EventTimeLogEndReason::Paused);
            $event->update(['deleted_reason' => $reason, 'updated_by' => $actor->id]);
            $event->delete();
        });
    }

    private function assertStatusCanChange(Event $event, int $statusId): void
    {
        if ((int) $event->status_id === $statusId || $event->canChangeStatus()) {
            return;
        }

        throw ValidationException::withMessages([
            'status_id' => __('The status of a completed event cannot be changed.'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, User $actor, ?Event $current = null): array
    {
        $status = $this->resolveStatus((int) $data['status_id']);
        $startAt = CarbonImmutable::parse($data['start_at']);
        $endAt = empty($data['end_at']) ? null : CarbonImmutable::parse($data['end_at']);

        return [
            'contact_id' => $data['contact_id'],
            'name' => $data['name'],
            'event_type_id' => $data['event_type_id'],
            'status_id' => $status->id,
            'direction' => $data['direction'] ?? null,
            'outcome' => $data['outcome'] ?? null,
            'description' => $data['description'] ?? null,
            'start_at' => $startAt,
            'end_at' => $endAt,
            'minutes' => $endAt === null ? null : (int) $startAt->diffInMinutes($endAt),
            'completed_at' => $this->completedAt($data, $status, $current),
            'notes' => $data['notes'] ?? null,
            'location' => $data['location'] ?? null,
            ...$this->saleLink($data),
            'user_id' => $data['user_id'] ?? $current?->user_id ?? $actor->id,
            'updated_by' => $actor->id,
        ];
    }

    /**
     * Cancelled events free their slot, so they do not block a new one.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function ensureUserIsAvailable(array $attributes, ?Event $current = null): void
    {
        if (Status::query()->find($attributes['status_id'])?->status === StatusLifecycle::Cancel) {
            return;
        }

        $overlaps = Event::query()
            ->where('user_id', $attributes['user_id'])
            ->when($current, fn ($query) => $query->whereKeyNot($current->id))
            ->whereDoesntHave('status', fn ($status) => $status->where('status', StatusLifecycle::Cancel))
            ->overlapping($attributes['start_at'], $attributes['end_at'])
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages([
                'start_at' => __('The user already has an event scheduled in the selected period.'),
            ]);
        }
    }

    private function closeTimersIfCompleted(Event $event): void
    {
        if ($event->load('status')->status?->status === StatusLifecycle::Completed) {
            $this->timers->closeAll($event, EventTimeLogEndReason::Completed);
        }
    }

    private function resolveStatus(int $statusId): Status
    {
        $status = Status::query()->findOrFail($statusId);

        if ($status->type !== StatusType::Event) {
            throw ValidationException::withMessages([
                'status_id' => __('The selected status is invalid for an event.'),
            ]);
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function completedAt(array $data, Status $status, ?Event $current): ?CarbonInterface
    {
        if (! empty($data['completed_at'])) {
            return CarbonImmutable::parse($data['completed_at']);
        }

        if ($status->status !== StatusLifecycle::Completed) {
            return null;
        }

        return $current?->completed_at ?? now();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{sale_id: int|null, opportunity_id: int|null}
     */
    private function saleLink(array $data): array
    {
        $saleId = $data['sale_id'] ?? null;

        if (empty($data['opportunity_id'])) {
            return ['sale_id' => $saleId, 'opportunity_id' => null];
        }

        $opportunity = Opportunity::query()->findOrFail($data['opportunity_id']);

        if ($saleId !== null && (int) $saleId !== $opportunity->sale_id) {
            throw ValidationException::withMessages([
                'opportunity_id' => __('The opportunity does not belong to the selected sale.'),
            ]);
        }

        return ['sale_id' => $opportunity->sale_id, 'opportunity_id' => $opportunity->id];
    }
}
