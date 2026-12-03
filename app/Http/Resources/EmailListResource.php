<?php

namespace App\Http\Resources;

use App\Models\Contact;
use App\Models\Event;
use App\Models\Opportunity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmailListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'parent' => $this->whenLoaded('parent', fn () => [
                'id' => $this->parent->id,
                'subject' => $this->parent->subject,
            ]),
            'subject' => $this->subject,
            'to' => $this->to,
            'bcc' => $this->bcc,
            'status' => $this->status?->value,
            'documentable_type' => $this->documentable_type,
            'documentable_id' => $this->documentable_id,
            'documentable_name' => $this->documentName(),
            'documentable_slug' => $this->documentSlug(),
            'attachments_count' => $this->whenCounted('attachments'),
            'sent_at' => $this->sent_at,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'created_by_user' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy?->id,
                'name' => $this->createdBy?->name,
                'login' => $this->createdBy?->login,
            ]),
        ];
    }

    /**
     * Only contacts, events and opportunities have a name; quotes, invoices and payments go by their slug.
     */
    private function documentName(): ?string
    {
        if (! $this->relationLoaded('documentable')) {
            return null;
        }

        $document = $this->documentable;

        return $document instanceof Contact || $document instanceof Event || $document instanceof Opportunity
            ? $document->name
            : null;
    }

    private function documentSlug(): ?string
    {
        return $this->relationLoaded('documentable') ? $this->documentable?->slug : null;
    }
}
