<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'name_spanish' => $this->name_spanish,
            'order' => $this->order,
            'priority' => $this->priority,
            'color' => $this->color,
            'type' => $this->type?->value,
            'status' => $this->status?->value,
        ];
    }
}
