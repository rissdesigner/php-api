<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'contact_id' => $this->contact_id,
            'name' => $this->name,
            'event_type_id' => $this->event_type_id,
            'event_type' => new EventTypeResource($this->whenLoaded('eventType')),
            'status_id' => $this->status_id,
            'status' => new StatusResource($this->whenLoaded('status')),
            'direction' => $this->direction,
            'outcome' => $this->outcome,
            'description' => $this->description,
            'start_at' => $this->start_at,
            'duration_seconds' => $this->duration_seconds,
            'end_at' => $this->end_at,
            'completed_at' => $this->completed_at,
            'minutes' => $this->minutes,
            'notes' => $this->notes,
            'location' => $this->location,
            'sale_id' => $this->sale_id,
            'opportunity_id' => $this->opportunity_id,
            'user_id' => $this->user_id,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
