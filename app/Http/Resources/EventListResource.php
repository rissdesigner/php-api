<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\IncludesLockFlags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventListResource extends JsonResource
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
            'contact_name' => $this->whenLoaded('contact', fn () => $this->contact?->name),
            'name' => $this->name,
            'event_type_id' => $this->event_type_id,
            'event_type' => new EventTypeResource($this->whenLoaded('eventType')),
            'status_id' => $this->status_id,
            'status' => new StatusResource($this->whenLoaded('status')),
            ...$this->lockFlags(),
            'direction' => $this->direction,
            'outcome' => $this->outcome,
            'start_at' => $this->start_at,
            'duration_seconds' => $this->duration_seconds,
            'end_at' => $this->end_at,
            'completed_at' => $this->completed_at,
            'sale_id' => $this->sale_id,
            'sale' => new SaleRelatedResource($this->whenLoaded('sale')),
            'opportunity_id' => $this->opportunity_id,
            'location' => $this->location,
            'user_id' => $this->user_id,
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'user_login' => $this->whenLoaded('user', fn () => $this->user?->login),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
