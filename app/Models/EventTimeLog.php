<?php

namespace App\Models;

use App\Enums\EventTimeLogEndReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventTimeLog extends Model
{
    protected $fillable = [
        'event_id',
        'user_id',
        'started_at',
        'last_synced_at',
        'ended_at',
        'seconds',
        'end_reason',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'ended_at' => 'datetime',
            'seconds' => 'integer',
            'end_reason' => EventTimeLogEndReason::class,
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRunning(): bool
    {
        return $this->ended_at === null;
    }

    // Seconds including the segment since the last heartbeat.
    public function elapsedSeconds(): int
    {
        if (! $this->isRunning()) {
            return $this->seconds;
        }

        return $this->seconds + max(0, (int) $this->last_synced_at->diffInSeconds(now()));
    }
}
