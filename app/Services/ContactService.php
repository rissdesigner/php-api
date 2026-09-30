<?php

namespace App\Services;

use App\Enums\Language;
use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use App\Enums\TagType;
use App\Models\Address;
use App\Models\Contact;
use App\Models\ContactAddress;
use App\Models\ContactBusiness;
use App\Models\ContactEvent;
use App\Models\ContactLog;
use App\Models\ContactPhone;
use App\Models\Event;
use App\Models\Status;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ContactService
{
    public function __construct(private OpportunityService $opportunities) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, User $actor): Contact
    {
        return DB::transaction(function () use ($data, $actor): Contact {
            $contact = Contact::query()->create($this->attributes($data, $actor, creating: true));
            $this->syncRelations($contact, $data, $actor);

            return $contact;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Contact $contact, array $data, User $actor): Contact
    {
        return DB::transaction(function () use ($contact, $data, $actor): Contact {
            $contact->fill($this->attributes($data, $actor, creating: false));
            $contact->save();
            $this->syncRelations($contact, $data, $actor);

            return $contact;
        });
    }

    public function storeImage(Contact $contact, UploadedFile $file, User $actor): Contact
    {
        $path = sprintf(
            'contacts/%d/%s_image.%s',
            $contact->id,
            now()->format('Y-m-d'),
            $file->guessExtension() ?: $file->extension()
        );

        $this->deleteStoredImage($contact);
        Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));

        $contact->update([
            'image_profile' => $path,
            'updated_by' => $actor->id,
        ]);

        return $contact;
    }

    public function deleteImage(Contact $contact, User $actor): Contact
    {
        $this->deleteStoredImage($contact);

        $contact->update([
            'image_profile' => null,
            'updated_by' => $actor->id,
        ]);

        return $contact;
    }

    public function destroy(Contact $contact, User $actor): void
    {
        $this->deleteStoredImage($contact);
        Storage::disk('public')->deleteDirectory('contacts/'.$contact->id);

        DB::transaction(function () use ($contact, $actor): void {
            $contact->update(['updated_by' => $actor->id]);
            $this->softDeletePhones($contact, $actor);
            $this->softDeletePivots($contact);
            $contact->delete();
        });
    }

    public function updateStatus(Contact $contact, int $statusId, User $actor): Contact
    {
        return DB::transaction(function () use ($contact, $statusId, $actor): Contact {
            $previous = $contact->status;
            $next = Status::query()->findOrFail($statusId);

            if ($contact->status_id === $statusId) {
                return $contact;
            }

            $contact->update([
                'status_id' => $statusId,
                'updated_by' => $actor->id,
            ]);

            $oldName = $previous?->localizedName($actor->language) ?? '-';
            $newName = $next->localizedName($actor->language);

            ContactLog::query()->create([
                'contact_id' => $contact->id,
                'name' => "{$oldName} => {$newName}",
                'type' => LogVisibility::Public,
                'priority' => LogPriority::Medium,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            return $contact->fresh();
        });
    }

    private function deleteStoredImage(Contact $contact): void
    {
        if ($contact->image_profile) {
            Storage::disk('public')->delete($contact->image_profile);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, User $actor, bool $creating): array
    {
        $attributes = ['updated_by' => $actor->id];
        $fields = [
            'name', 'type', 'email', 'job_title', 'tax_id', 'description', 'client_at',
            'company_id', 'country_id', 'contact_business_id', 'status_id', 'score',
            'notes', 'language', 'contact_method',
        ];

        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = $data[$field];
            }
        }

        if ($creating || array_key_exists('user_id', $data)) {
            $attributes['user_id'] = $data['user_id'] ?? $actor->id;
        }

        if ($creating && ! array_key_exists('status_id', $data)) {
            $attributes['status_id'] = Status::query()->where('code', 'CN_NEW')->value('id');
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncRelations(Contact $contact, array $data, User $actor): void
    {
        if (array_key_exists('phones', $data)) {
            $this->syncPhones($contact, $data['phones'], $actor);
        }

        if (array_key_exists('addresses', $data)) {
            $this->syncAddresses($contact, $data['addresses'], $actor);
        }

        if (array_key_exists('events', $data)) {
            $this->syncEvents($contact, $data['events'], $actor);
        }

        if (array_key_exists('contacts', $data)) {
            $this->syncRelatedContacts($contact, $data['contacts'], $actor);
        }

        if (array_key_exists('tags', $data)) {
            $this->opportunities->syncTags($contact, $data['tags'], $actor, TagType::Contact);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $contacts
     */
    private function syncRelatedContacts(Contact $contact, array $contacts, User $actor): void
    {
        $keepIds = [];

        foreach ($contacts as $index => $payload) {
            $keepIds[] = isset($payload['id'])
                ? $this->linkRelatedContact($contact, $payload, $index, $actor)
                : $this->createRelatedContact($contact, $payload, $index, $actor);
        }

        $query = $contact->contacts();

        if ($keepIds !== []) {
            $query->whereNotIn('id', $keepIds);
        }

        $query->update([
            'company_id' => null,
            'updated_by' => $actor->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function linkRelatedContact(Contact $contact, array $payload, int $index, User $actor): int
    {
        $related = Contact::query()->find($payload['id']);

        if (! $related || $related->id === $contact->id) {
            throw ValidationException::withMessages([
                "contacts.{$index}.id" => __('validation.exists', ['attribute' => "contacts.{$index}.id"]),
            ]);
        }

        $related->update([
            'company_id' => $contact->id,
            'updated_by' => $actor->id,
        ]);

        return $related->id;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createRelatedContact(Contact $contact, array $payload, int $index, User $actor): int
    {
        $businessId = ContactBusiness::query()
            ->where('country_id', $contact->country_id)
            ->where('type', $payload['type'])
            ->value('id');

        if (! $businessId) {
            throw ValidationException::withMessages([
                "contacts.{$index}.type" => __('validation.exists', ['attribute' => "contacts.{$index}.type"]),
            ]);
        }

        return Contact::query()->create([
            'name' => $payload['name'],
            'type' => $payload['type'],
            'email' => $payload['email'] ?? null,
            'job_title' => $payload['job_title'] ?? null,
            'company_id' => $contact->id,
            'country_id' => $contact->country_id,
            'language' => $contact->language ?? Language::English,
            'contact_method' => $contact->contact_method,
            'user_id' => $contact->user_id,
            'status_id' => Status::query()->where('code', 'CN_NEW')->value('id'),
            'contact_business_id' => $businessId,
            'updated_by' => $actor->id,
        ])->id;
    }

    /**
     * @param  list<array<string, mixed>>  $phones
     */
    private function syncPhones(Contact $contact, array $phones, User $actor): void
    {
        $keepIds = [];

        $mainId = null;

        foreach ($phones as $index => $payload) {
            $phone = $this->upsertPhone($contact, $payload, $index, $actor);
            $keepIds[] = $phone->id;

            if ($payload['main'] ?? false) {
                $mainId = $phone->id;
            }
        }

        $contact->phones()
            ->whereNotIn('id', $keepIds === [] ? [0] : $keepIds)
            ->get()
            ->each(function (ContactPhone $phone) use ($actor): void {
                $phone->update(['updated_by' => $actor->id]);
                $phone->delete();
            });

        $this->promoteSingleMainPhone($contact, $mainId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertPhone(Contact $contact, array $payload, int $index, User $actor): ContactPhone
    {
        $values = [
            'country_id' => $payload['country_id'],
            'phone' => $payload['phone'],
            'type' => $payload['type'],
            'main' => $payload['main'] ?? false,
            'description' => $payload['description'] ?? null,
            'updated_by' => $actor->id,
        ];

        if (! isset($payload['id'])) {
            return $contact->phones()->create($values);
        }

        $phone = $contact->phones()->withTrashed()->whereKey($payload['id'])->first();

        if (! $phone) {
            throw ValidationException::withMessages([
                "phones.{$index}.id" => __('validation.exists', ['attribute' => "phones.{$index}.id"]),
            ]);
        }

        $phone->fill($values);

        if ($phone->trashed()) {
            $phone->restore();
        }

        $phone->save();

        return $phone;
    }

    /**
     * @param  list<array<string, mixed>>  $addresses
     */
    private function syncAddresses(Contact $contact, array $addresses, User $actor): void
    {
        $keepIds = [];

        $mainId = null;

        foreach ($addresses as $index => $payload) {
            $address = $this->upsertAddress($contact, $payload, $index, $actor);
            $this->attachOrRestoreAddress($contact, $address, $payload['main'] ?? false);
            $keepIds[] = $address->id;

            if ($payload['main'] ?? false) {
                $mainId = $address->id;
            }
        }

        $detachIds = $contact->addresses()->pluck('addresses.id')->diff($keepIds);

        if ($detachIds->isNotEmpty()) {
            ContactAddress::query()
                ->where('contact_id', $contact->id)
                ->whereIn('address_id', $detachIds)
                ->delete();
        }

        $this->promoteSingleMainAddress($contact, $mainId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertAddress(Contact $contact, array $payload, int $index, User $actor): Address
    {
        $values = $this->addressValues($payload, $actor);

        if (! isset($payload['id'])) {
            return Address::query()->create($values);
        }

        $linked = ContactAddress::withTrashed()
            ->where('contact_id', $contact->id)
            ->where('address_id', $payload['id'])
            ->exists();
        $address = $linked ? Address::query()->find($payload['id']) : null;

        if (! $address) {
            throw ValidationException::withMessages([
                "addresses.{$index}.id" => __('validation.exists', ['attribute' => "addresses.{$index}.id"]),
            ]);
        }

        $address->update($values);

        return $address;
    }

    private function attachOrRestoreAddress(Contact $contact, Address $address, bool $main): void
    {
        $pivot = ContactAddress::withTrashed()
            ->where('contact_id', $contact->id)
            ->where('address_id', $address->id)
            ->first();

        if ($pivot === null) {
            $contact->addresses()->attach($address->id, ['main' => $main]);

            return;
        }

        $pivot->main = $main;

        if ($pivot->trashed()) {
            $pivot->restore();
        }

        $pivot->save();
    }

    private function promoteSingleMainPhone(Contact $contact, ?int $preferredId): void
    {
        $preferredId ??= $contact->phones()->orderBy('id')->value('id');

        if (! $preferredId) {
            return;
        }

        $contact->phones()->whereKeyNot($preferredId)->update(['main' => false]);
        $contact->phones()->whereKey($preferredId)->update(['main' => true]);
    }

    private function promoteSingleMainAddress(Contact $contact, ?int $preferredId): void
    {
        $active = ContactAddress::query()
            ->where('contact_id', $contact->id)
            ->whereNull('deleted_at');

        $preferredId ??= (clone $active)->orderBy('id')->value('address_id');

        if (! $preferredId) {
            return;
        }

        (clone $active)->where('address_id', '!=', $preferredId)->update(['main' => false]);
        (clone $active)->where('address_id', $preferredId)->update(['main' => true]);
    }

    /**
     * @param  list<array<string, mixed>>  $events
     */
    private function syncEvents(Contact $contact, array $events, User $actor): void
    {
        $keepIds = [];

        foreach ($events as $index => $payload) {
            $event = $this->upsertEvent($contact, $payload, $index, $actor);
            $this->attachOrRestoreEvent($contact, $event, $payload);
            $keepIds[] = $event->id;
        }

        $detachIds = $contact->events()->pluck('events.id')->diff($keepIds);

        if ($detachIds->isNotEmpty()) {
            ContactEvent::query()
                ->where('contact_id', $contact->id)
                ->whereIn('event_id', $detachIds)
                ->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertEvent(Contact $contact, array $payload, int $index, User $actor): Event
    {
        $values = $this->eventValues($payload, $actor);

        if (! isset($payload['id'])) {
            return Event::query()->create($values);
        }

        $linked = ContactEvent::withTrashed()
            ->where('contact_id', $contact->id)
            ->where('event_id', $payload['id'])
            ->exists();
        $event = $linked ? Event::query()->find($payload['id']) : null;

        if (! $event) {
            throw ValidationException::withMessages([
                "events.{$index}.id" => __('validation.exists', ['attribute' => "events.{$index}.id"]),
            ]);
        }

        $event->update($values);

        return $event;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function attachOrRestoreEvent(Contact $contact, Event $event, array $payload): void
    {
        $values = [
            'confirmed' => $payload['confirmed'] ?? false,
            'attended' => $payload['attended'] ?? false,
        ];
        $pivot = ContactEvent::withTrashed()
            ->where('contact_id', $contact->id)
            ->where('event_id', $event->id)
            ->first();

        if ($pivot === null) {
            $contact->events()->attach($event->id, $values);

            return;
        }

        if ($pivot->trashed()) {
            $pivot->restore();
        }

        $pivot->update($values);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function addressValues(array $payload, User $actor): array
    {
        return [
            'type' => $payload['type'],
            'line_1' => $payload['line_1'],
            'line_2' => $payload['line_2'] ?? null,
            'neighborhood' => $payload['neighborhood'] ?? null,
            'city' => $payload['city'],
            'municipality' => $payload['municipality'] ?? null,
            'zip_code' => $payload['zip_code'],
            'country_id' => $payload['country_id'],
            'state_id' => $payload['state_id'],
            'updated_by' => $actor->id,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function eventValues(array $payload, User $actor): array
    {
        return [
            'name' => $payload['name'],
            'type' => $payload['type'],
            'description' => $payload['description'] ?? null,
            'start_at' => $payload['start_at'],
            'end_at' => $payload['end_at'] ?? null,
            'status' => $payload['status'] ?? 'pending',
            'minutes' => $payload['minutes'] ?? null,
            'notes' => $payload['notes'] ?? null,
            'location' => $payload['location'] ?? null,
            'user_id' => $payload['user_id'] ?? $actor->id,
            'updated_by' => $actor->id,
        ];
    }

    private function softDeletePhones(Contact $contact, User $actor): void
    {
        $contact->phones->each(function (ContactPhone $phone) use ($actor): void {
            $phone->update(['updated_by' => $actor->id]);
            $phone->delete();
        });
    }

    private function softDeletePivots(Contact $contact): void
    {
        ContactAddress::query()->where('contact_id', $contact->id)->delete();
        ContactEvent::query()->where('contact_id', $contact->id)->delete();
    }
}
