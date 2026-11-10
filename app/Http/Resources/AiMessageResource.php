<?php

namespace App\Http\Resources;

use App\Models\AiMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiMessage
 */
class AiMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->ai_conversation_id,
            'role' => $this->role->value,
            'content' => $this->content,
            'citations' => $this->citations ?? [],
            'tools' => $this->tools ?? [],
            'provider' => $this->provider,
            'model' => $this->model,
            'created_at' => $this->created_at,
        ];
    }
}
