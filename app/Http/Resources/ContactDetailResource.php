<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\IncludesLockFlags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContactDetailResource extends JsonResource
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
            'name' => $this->name,
            'type' => $this->type,
            'email' => $this->email,
            'job_title' => $this->job_title,
            'tax_id' => $this->tax_id,
            'description' => $this->description,
            'client_at' => $this->client_at,
            'user_id' => $this->user_id,
            'user_login' => $this->user?->login,
            'user_name' => $this->user?->name,
            'company_contact_id' => $this->company_contact_id,
            'company_name' => $this->companyContact?->name,
            'country_id' => $this->country_id,
            'contact_business_id' => $this->contact_business_id,
            'contact_origin_id' => $this->contact_origin_id,
            'status_id' => $this->status_id,
            'score' => $this->score,
            'image_profile' => $this->image_profile,
            'notes' => $this->notes,
            'language' => $this->language?->value,
            'contact_method' => $this->contact_method?->value,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'business' => new ContactBusinessResource($this->whenLoaded('business')),
            'contact_origin' => new ContactOriginResource($this->whenLoaded('contactOrigin')),
            'status' => new StatusResource($this->whenLoaded('status')),
            ...$this->lockFlags(),
            'phones' => ContactPhoneResource::collection($this->whenLoaded('phones')),
            'addresses' => AddressResource::collection($this->whenLoaded('addresses')),
            'contacts' => ContactRelatedResource::collection($this->whenLoaded('contacts')),
            'events' => EventResource::collection($this->whenLoaded('events')),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
        ];
    }
}
