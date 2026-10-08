<?php

namespace App\Http\Resources;

use App\Models\EventTimeLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EventTimeLog
 */
class EventTimerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $running = $this->isRunning();
        $pending = $running ? $this->elapsedSeconds() - $this->seconds : 0;

        return [
            'event' => [
                'id' => $this->event->id,
                'name' => $this->event->name,
                'contact_id' => $this->event->contact_id,
            ],
            'running' => $running,
            'elapsed_seconds' => (int) $this->event->duration_seconds + $pending,
        ];
    }
}
