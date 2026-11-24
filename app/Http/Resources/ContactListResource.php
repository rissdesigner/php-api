<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\IncludesLockFlags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContactListResource extends JsonResource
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
            'ref' => 'CON-'.$this->id,
            'name' => $this->name,
            'type' => $this->type,
            'email' => $this->email,
            'job_title' => $this->job_title,
            'tax_id' => $this->tax_id,
            'description' => $this->description,
            'client_at' => $this->client_at,
            'client_type' => $this->client_at ? 'client' : 'prospect',
            'user_id' => $this->user_id,
            'user_login' => $this->user?->login,
            'user_name' => $this->user?->name,
            'company_contact_id' => $this->company_contact_id,
            'company_name' => $this->companyContact?->name,
            'country_id' => $this->country_id,
            'contact_business_id' => $this->contact_business_id,
            'status_id' => $this->status_id,
            'score' => $this->score,
            'image_profile' => $this->image_profile,
            'notes' => $this->notes,
            'language' => $this->language?->value,
            'contact_method' => $this->contact_method?->value,
            'address_name' => $this->mainAddressName(),
            'phone' => $this->mainPhoneNumber(),
            'phone_type' => $this->mainPhoneType(),
            'primary_contact_name' => $this->type === 'company'
                ? $this->whenLoaded('primaryContact', fn () => $this->primaryContact?->name)
                : null,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'business' => new ContactBusinessResource($this->whenLoaded('business')),
            'status' => new StatusResource($this->whenLoaded('status')),
            ...$this->lockFlags(),
            'summary' => [
                'addresses' => $this->addresses_count,
                'phones' => $this->phones_count,
                'pending_events' => $this->pending_events_count,
                'related_contacts' => $this->contacts_count,
            ],
        ];
    }

    private function mainAddressName(): ?string
    {
        $address = $this->relationLoaded('mainAddress')
            ? $this->mainAddress->first()
            : null;

        if (! $address) {
            return null;
        }

        return collect([
            $address->country?->name,
            $address->state?->name,
            $address->city,
            $address->line_1,
        ])->filter()->implode(', ');
    }

    private function mainPhoneNumber(): ?string
    {
        $phone = $this->relationLoaded('mainPhone') ? $this->mainPhone : null;

        if (! $phone) {
            return null;
        }

        $code = $phone->country?->calling_code;

        if (! $code) {
            return $phone->phone;
        }

        return '('.$code.') '.$phone->phone;
    }

    private function mainPhoneType(): ?string
    {
        $phone = $this->relationLoaded('mainPhone') ? $this->mainPhone : null;

        return $phone?->type;
    }
}
