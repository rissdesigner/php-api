<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class EmailDetailResource extends EmailListResource
{
    private bool $includesError = false;

    public function withError(bool $include = true): static
    {
        $this->includesError = $include;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'body' => $this->body,
            'attachments' => EmailAttachmentResource::collection($this->whenLoaded('attachments')),
            'error' => $this->when($this->includesError, fn () => $this->error),
        ];
    }
}
