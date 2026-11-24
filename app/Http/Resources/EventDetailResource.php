<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\IncludesLockFlags;
use App\Services\EventTimerService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventDetailResource extends JsonResource
{
    use IncludesLockFlags;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'contact_id' => $this->contact_id,
            'contact' => $this->whenLoaded('contact', fn () => $this->contact === null ? null : [
                'id' => $this->contact->id,
                'name' => $this->contact->name,
            ]),
            'name' => $this->name,
            'event_type_id' => $this->event_type_id,
            'event_type' => new EventTypeResource($this->whenLoaded('eventType')),
            'status_id' => $this->status_id,
            'status' => new StatusResource($this->whenLoaded('status')),
            ...$this->lockFlags(),
            'direction' => $this->direction,
            'outcome' => $this->outcome,
            'description' => $this->description,
            'start_at' => $this->start_at,
            'duration_seconds' => $this->duration_seconds,
            'timer' => [
                'running' => $this->timers()->isRunningFor($this->resource, $request->user()),
                'elapsed_seconds' => $this->timers()->elapsedFor($this->resource, $request->user()),
            ],
            'end_at' => $this->end_at,
            'completed_at' => $this->completed_at,
            'minutes' => $this->minutes,
            'notes' => $this->notes,
            'location' => $this->location,
            'sale_id' => $this->sale_id,
            'sale_slug' => $this->whenLoaded('sale', fn () => $this->sale?->slug),
            'sale' => new SaleRelatedResource($this->whenLoaded('sale')),
            'opportunity_id' => $this->opportunity_id,
            'opportunity' => $this->whenLoaded('opportunity', fn () => $this->opportunity === null ? null : [
                'id' => $this->opportunity->id,
                'slug' => $this->opportunity->slug,
                'name' => $this->opportunity->name,
            ]),
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', fn () => $this->userSummary($this->user)),
            'updated_by' => $this->updated_by,
            'updated_by_user' => $this->whenLoaded('updatedBy', fn () => $this->userSummary($this->updatedBy)),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    private function timers(): EventTimerService
    {
        return app(EventTimerService::class);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function userSummary(mixed $user): ?array
    {
        return $user === null ? null : [
            'id' => $user->id,
            'name' => $user->name,
            'login' => $user->login,
        ];
    }
}
