<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\ResolvesLogEmail;
use App\Http\Resources\Concerns\ResolvesLogViewerReaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContactLogDetailResource extends JsonResource
{
    use ResolvesLogEmail, ResolvesLogViewerReaction;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'contact_id' => $this->contact_id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'type' => $this->type?->value,
            'priority' => $this->priority?->value,
            'score' => $this->score,
            'description' => $this->description,
            'comment' => $this->comment,
            'email' => $this->logEmail(),
            'created_by' => $this->created_by,
            'created_by_login' => $this->createdBy?->login,
            'created_by_name' => $this->createdBy?->name,
            'updated_by' => $this->updated_by,
            'updated_by_login' => $this->updatedBy?->login,
            'updated_by_name' => $this->updatedBy?->name,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'viewer_reaction' => $this->viewerReactionValue($request),
            'summary' => [
                'likes' => $this->likes_count ?? 0,
                'dislikes' => $this->dislikes_count ?? 0,
            ],
            'attachments' => ContactLogAttachmentResource::collection($this->whenLoaded('attachments')),
            'reactions' => ContactLogReactionResource::collection($this->whenLoaded('reactions')),
        ];
    }
}
