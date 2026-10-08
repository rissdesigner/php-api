<?php

namespace App\Services;

use App\Enums\EventTimeLogEndReason;
use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use App\Models\Event;
use App\Models\Opportunity;
use App\Models\Status;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventService
{
    public function __construct(
        private EventTimerService $timers,
        private SequenceService $sequences,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Event
    {
        return DB::transaction(function () use ($data, $actor): Event {
            $event = Event::query()->create([
                ...$this->attributes($data, $actor),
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
        return DB::transaction(function () use ($event, $data, $actor): Event {
            $event->update($this->attributes($data, $actor, $event));
            $this->closeTimersIfCompleted($event);

            return $event;
        });
    }

    /**
     * @param  array{status_id: int, completed_at?: string|null}  $data
     */
    public function updateStatus(Event $event, array $data, User $actor): Event
    {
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
