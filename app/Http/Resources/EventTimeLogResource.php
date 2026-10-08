<?php

namespace App\Http\Resources;

use App\Models\EventTimeLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EventTimeLog
 */
class EventTimeLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', fn () => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'login' => $this->user->login,
            ]),
            'started_at' => $this->started_at,
            'ended_at' => $this->ended_at,
            'seconds' => $this->elapsedSeconds(),
            'end_reason' => $this->end_reason,
        ];
    }
}
