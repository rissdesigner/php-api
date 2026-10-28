<?php

namespace App\Http\Resources;

use App\Models\AiGeneration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiGeneration
 */
class AiGenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'contact_id' => $this->contact_id,
            'event_id' => $this->event_id,
            'type' => $this->type->value,
            'content' => $this->content,
            'provider' => $this->provider,
            'model' => $this->model,
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy === null ? null : [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
                'login' => $this->createdBy->login,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
