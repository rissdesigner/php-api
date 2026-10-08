<?php

namespace App\Services;

use App\Enums\EventTimeLogEndReason;
use App\Enums\StatusLifecycle;
use App\Models\Event;
use App\Models\EventTimeLog;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventTimerService
{
    // Without a heartbeat for this long the browser is assumed closed.
    public const STALE_AFTER_SECONDS = 120;

    /**
     * The user's current timer: the open segment, or the last one paused on a still open event.
     */
    public function active(User $user): ?EventTimeLog
    {
        $log = EventTimeLog::query()->with('event.status')->where('user_id', $user->id)
            ->latest('started_at')->latest('id')->first();

        if ($log === null || $log->event === null || $this->isCompleted($log->event)) {
            return null;
        }

        if ($this->isStale($log)) {
            DB::transaction(fn () => $this->closeStale($log));
        }

        $resumable = [EventTimeLogEndReason::Paused, EventTimeLogEndReason::Stale, EventTimeLogEndReason::Logout];

        return $log->isRunning() || in_array($log->end_reason, $resumable, true) ? $log : null;
    }

    public function start(Event $event, User $user, bool $force = false): EventTimeLog
    {
        if ($this->isCompleted($event)) {
            throw ValidationException::withMessages([
                'event' => __('The timer cannot be started on a completed event.'),
            ]);
        }

        return DB::transaction(function () use ($event, $user, $force): EventTimeLog {
            $open = $this->openLogFor($user, lock: true);

            if ($open !== null && $open->event_id === $event->id && ! $this->isStale($open)) {
                return $open;
            }

            if ($open !== null) {
                $this->closeOpenLog($open, $force);
            }

            $now = now();

            return $event->timeLogs()->create([
                'user_id' => $user->id,
                'started_at' => $now,
                'last_synced_at' => $now,
            ]);
        });
    }

    public function pause(Event $event, User $user): ?EventTimeLog
    {
        return DB::transaction(function () use ($event, $user): ?EventTimeLog {
            $log = $event->timeLogs()->where('user_id', $user->id)->whereNull('ended_at')->lockForUpdate()->first();

            if ($log !== null) {
                $this->close($log, EventTimeLogEndReason::Paused);
            }

            return $log;
        });
    }

    public function sync(Event $event, User $user): ?EventTimeLog
    {
        return DB::transaction(function () use ($event, $user): ?EventTimeLog {
            $log = $event->timeLogs()->where('user_id', $user->id)->whereNull('ended_at')->lockForUpdate()->first();

            if ($log === null) {
                return null;
            }

            $log->update(['seconds' => $log->elapsedSeconds(), 'last_synced_at' => now()]);
            $this->refreshDuration($event);

            return $log;
        });
    }

    // Closes every open segment of the event, whoever is timing it.
    public function closeAll(Event $event, EventTimeLogEndReason $reason): void
    {
        $event->timeLogs()->whereNull('ended_at')->lockForUpdate()->get()
            ->each(fn (EventTimeLog $log) => $this->close($log, $reason));

        $this->refreshDuration($event);
    }

    public function pauseAllFor(User $user): void
    {
        DB::transaction(function () use ($user): void {
            EventTimeLog::query()->where('user_id', $user->id)->whereNull('ended_at')->lockForUpdate()->get()
                ->each(fn (EventTimeLog $log) => $this->close($log, EventTimeLogEndReason::Logout));
        });
    }

    // Recorded total plus the user's segment in progress.
    public function elapsedFor(Event $event, ?User $user): int
    {
        $open = $user === null ? null : $this->openSegment($event, $user);

        return (int) $event->duration_seconds + ($open === null ? 0 : $open->elapsedSeconds() - $open->seconds);
    }

    public function isRunningFor(Event $event, ?User $user): bool
    {
        return $user !== null && $this->openSegment($event, $user) !== null;
    }

    private function openSegment(Event $event, User $user): ?EventTimeLog
    {
        $log = $event->timeLogs()->where('user_id', $user->id)->whereNull('ended_at')->first();

        return $log === null || $this->isStale($log) ? null : $log;
    }

    private function closeOpenLog(EventTimeLog $open, bool $force): void
    {
        // The event was deleted while its timer was running.
        if ($open->event === null) {
            $this->close($open, EventTimeLogEndReason::Paused);

            return;
        }

        if ($this->isStale($open)) {
            $this->closeStale($open);

            return;
        }

        if (! $force) {
            throw new HttpResponseException(response()->json([
                'message' => __('Another event has a running timer.'),
                'data' => ['id' => $open->event->id, 'name' => $open->event->name],
            ], 409));
        }

        $this->close($open, EventTimeLogEndReason::Switched);
    }

    // Keeps the time saved by the last heartbeat; the gap is not counted.
    private function closeStale(EventTimeLog $log): void
    {
        $log->update(['ended_at' => $log->last_synced_at, 'end_reason' => EventTimeLogEndReason::Stale]);
        $this->refreshDuration($log->event);
    }

    private function close(EventTimeLog $log, EventTimeLogEndReason $reason): void
    {
        $log->update([
            'seconds' => $log->elapsedSeconds(),
            'ended_at' => now(),
            'end_reason' => $reason,
        ]);

        $this->refreshDuration($log->event);
    }

    private function refreshDuration(?Event $event): void
    {
        $event?->update(['duration_seconds' => (int) $event->timeLogs()->sum('seconds')]);
    }

    private function openLogFor(User $user, bool $lock = false): ?EventTimeLog
    {
        $query = EventTimeLog::query()->with('event')->where('user_id', $user->id)->whereNull('ended_at');

        return ($lock ? $query->lockForUpdate() : $query)->latest('started_at')->first();
    }

    private function isStale(EventTimeLog $log): bool
    {
        return $log->isRunning() && $log->last_synced_at->lt(now()->subSeconds(self::STALE_AFTER_SECONDS));
    }

    private function isCompleted(Event $event): bool
    {
        return $event->status?->status === StatusLifecycle::Completed;
    }
}
