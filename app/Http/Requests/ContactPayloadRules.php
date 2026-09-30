<?php

namespace App\Http\Requests;

use App\Enums\ContactMethod;
use App\Enums\EventType;
use App\Enums\Language;
use App\Models\Contact;
use App\Models\ContactBusiness;
use App\Models\Country;
use App\Models\Event;
use App\Models\Status;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ContactPayloadRules
{
    use NormalizesTagNames, ValidatesAddressPayload;

    /**
     * @return array<string, mixed>
     */
    protected function contactFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';
        $contact = $this->routeContact();

        return [
            'name' => [$presence, 'string', 'max:255'],
            'type' => [$presence, Rule::in(['company', 'person'])],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('contacts', 'tax_id')->ignore($contact)],
            'description' => ['sometimes', 'nullable', 'string'],
            'client_at' => ['sometimes', 'nullable', 'date'],
            'user_id' => ['sometimes', 'integer', Rule::exists(User::class, 'id')],
            'company_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists(Contact::class, 'id')->where('type', 'company'),
                Rule::notIn($contact ? [$contact->id] : []),
            ],
            'country_id' => [$presence, 'integer', Rule::exists(Country::class, 'id')],
            'contact_business_id' => [$presence, 'integer', Rule::exists(ContactBusiness::class, 'id')],
            'status_id' => ['sometimes', 'integer', Rule::exists(Status::class, 'id')],
            'score' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'language' => ['sometimes', Rule::enum(Language::class)],
            'contact_method' => [$presence, Rule::enum(ContactMethod::class)],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['required', 'string', 'max:255'],
        ];
    }

    protected function validateContactBusiness(Validator $validator): void
    {
        $contact = $this->routeContact();
        $sentBusiness = $this->exists('contact_business_id');
        $sentCountry = $this->exists('country_id');
        $sentType = $this->exists('type');

        if ($contact && ! $sentBusiness && ! $sentCountry && ! $sentType) {
            return;
        }

        $countryId = $this->input('country_id', $contact?->country_id);
        $type = $this->input('type', $contact?->type);
        $businessId = $this->input('contact_business_id', $contact?->contact_business_id);

        if (! $businessId || ! $countryId || ! $type) {
            return;
        }

        $matches = ContactBusiness::query()
            ->whereKey($businessId)
            ->where('country_id', $countryId)
            ->where('type', $type)
            ->exists();

        if (! $matches) {
            $validator->errors()->add(
                'contact_business_id',
                __('validation.exists', ['attribute' => 'contact_business_id'])
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function phoneFieldRules(): array
    {
        return [
            'phones' => ['sometimes', 'array'],
            'phones.*.id' => ['sometimes', 'integer', Rule::exists('contact_phones', 'id')->whereNull('deleted_at')],
            'phones.*.country_id' => ['required', 'integer', Rule::exists(Country::class, 'id')],
            'phones.*.phone' => ['required', 'string', 'max:30'],
            'phones.*.type' => ['required', Rule::in(['personal', 'business'])],
            'phones.*.main' => ['sometimes', 'boolean'],
            'phones.*.description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function eventFieldRules(): array
    {
        return [
            'events' => ['sometimes', 'array'],
            'events.*.id' => ['sometimes', 'integer', Rule::exists(Event::class, 'id')],
            'events.*.name' => ['required', 'string', 'max:255'],
            'events.*.type' => ['required', Rule::enum(EventType::class)],
            'events.*.description' => ['sometimes', 'nullable', 'string'],
            'events.*.start_at' => ['required', 'date'],
            'events.*.end_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:events.*.start_at'],
            'events.*.status' => ['sometimes', 'string', 'max:255'],
            'events.*.minutes' => ['sometimes', 'nullable', 'string'],
            'events.*.notes' => ['sometimes', 'nullable', 'string'],
            'events.*.location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'events.*.user_id' => ['sometimes', 'integer', Rule::exists(User::class, 'id')],
            'events.*.confirmed' => ['sometimes', 'boolean'],
            'events.*.attended' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function relatedContactFieldRules(): array
    {
        $contact = $this->routeContact();

        return [
            'contacts' => ['sometimes', 'array'],
            'contacts.*.id' => [
                'sometimes',
                'integer',
                Rule::exists(Contact::class, 'id'),
                Rule::notIn($contact ? [$contact->id] : []),
            ],
            'contacts.*.name' => ['required_without:contacts.*.id', 'string', 'max:255'],
            'contacts.*.type' => ['required_without:contacts.*.id', Rule::in(['company', 'person'])],
            'contacts.*.email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'contacts.*.job_title' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    protected function routeContact(): ?Contact
    {
        $contact = $this->route('contact');

        return $contact instanceof Contact ? $contact : null;
    }
}
