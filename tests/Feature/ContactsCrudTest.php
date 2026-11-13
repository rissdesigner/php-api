<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Contact;
use App\Models\ContactBusiness;
use App\Models\ContactOrigin;
use App\Models\Country;
use App\Models\Event;
use App\Models\EventType;
use App\Models\State;
use App\Models\Status;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactsCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_write_routes_require_authentication(): void
    {
        $contact = Contact::factory()->create();

        $this->postJson('/api/contact', [])->assertUnauthorized();
        $this->putJson("/api/contact/{$contact->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/contact/{$contact->id}")->assertUnauthorized();
        $this->postJson("/api/contact/{$contact->id}/image")->assertUnauthorized();
        $this->deleteJson("/api/contact/{$contact->id}/image")->assertUnauthorized();
    }

    public function test_it_creates_a_contact_with_nested_relations(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $state = State::factory()->create();

        $response = $this->actingAsApi($actor)->postJson('/api/contact', [
            ...$this->requiredContactPayload('company'),
            'name' => 'Acme',
            'email' => 'info@acme.com',
            'tax_id' => 'RFC123',
            'phones' => [$this->phonePayload($state->country)],
            'addresses' => [$this->addressPayload($state)],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Acme')
            ->assertJsonPath('data.type', 'company')
            ->assertJsonPath('data.user_id', $actor->id)
            ->assertJsonPath('data.updated_by', $actor->id)
            ->assertJsonPath('data.status.code', 'CN_NEW')
            ->assertJsonPath('data.contact_method', 'email')
            ->assertJsonCount(1, 'data.phones')
            ->assertJsonPath('data.phones.0.phone', '5551234567')
            ->assertJsonPath('data.phones.0.main', true)
            ->assertJsonPath('data.phones.0.updated_by', $actor->id)
            ->assertJsonCount(1, 'data.addresses')
            ->assertJsonPath('data.addresses.0.city', 'Austin')
            ->assertJsonPath('data.addresses.0.main', true)
            ->assertJsonPath('data.addresses.0.updated_by', $actor->id)
            ->assertJsonPath('data.events', []);

        $contact = Contact::query()->where('tax_id', 'RFC123')->first();

        $this->assertNotNull($contact);
        $this->assertSame($actor->id, $contact->user_id);
        $this->assertSame(1, $contact->phones()->count());
        $this->assertSame(1, $contact->addresses()->count());
    }

    public function test_user_id_defaults_to_the_authenticated_user(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAsApi($actor)
            ->postJson('/api/contact', [...$this->requiredContactPayload('person'), 'name' => 'Solo'])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $actor->id);

        $this->assertDatabaseHas('contacts', ['id' => $response->json('data.id'), 'created_by' => $actor->id]);
    }

    public function test_contacts_get_a_sequential_folio_that_cannot_be_edited(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $year = now()->year;

        $company = $this->actingAsApi($actor)->postJson('/api/contact', [
            ...$this->requiredContactPayload('company'),
            'name' => 'Acme',
            'contacts' => [['name' => 'Ada', 'type' => 'person']],
        ])->assertCreated();
        $person = $this->actingAsApi($actor)
            ->postJson('/api/contact', [...$this->requiredContactPayload('person'), 'slug' => 'CT-1999-999999'])
            ->assertCreated();

        $company->assertJsonPath('data.slug', sprintf('CT-%d-000001', $year));
        $this->assertSame(sprintf('CT-%d-000002', $year), Contact::query()->where('name', 'Ada')->value('slug'));
        $person->assertJsonPath('data.slug', sprintf('CT-%d-000003', $year));

        $this->actingAsApi($actor)
            ->putJson('/api/contact/'.$person->json('data.id'), [...$this->requiredContactPayload('person'), 'slug' => 'CT-1999-999999'])
            ->assertOk()
            ->assertJsonPath('data.slug', sprintf('CT-%d-000003', $year));
        $this->actingAsApi($actor)
            ->getJson('/api/contacts?filter[slug]='.$company->json('data.slug'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $company->json('data.id'));
    }

    public function test_it_rejects_duplicate_tax_id(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        Contact::factory()->create(['user_id' => $actor->id, 'tax_id' => 'RFC123']);

        $this->actingAsApi($actor)
            ->postJson('/api/contact', [
                ...$this->requiredContactPayload('company'),
                'name' => 'Other',
                'tax_id' => 'RFC123',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tax_id']);
    }

    public function test_company_contact_id_must_be_an_existing_company_and_not_self(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $person = Contact::factory()->person()->create(['user_id' => $actor->id]);
        $company = Contact::factory()->company()->create(['user_id' => $actor->id]);

        $this->actingAsApi($actor)
            ->postJson('/api/contact', [
                ...$this->requiredContactPayload('person'),
                'name' => 'Child',
                'company_contact_id' => $person->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_contact_id']);

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$company->id}", ['company_contact_id' => $company->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_contact_id']);
    }

    public function test_it_syncs_nested_relations_and_soft_deletes_removed_items(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $state = State::factory()->create();
        $contact = $this->createContactWithRelations($actor, $state);

        $keptPhone = $contact->phones->first();
        $removedPhone = $contact->phones->last();
        $keptAddress = $contact->addresses->first();
        $removedAddress = $contact->addresses->last();

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$contact->id}", [
                'phones' => [[
                    'id' => $keptPhone->id,
                    ...$this->phonePayload($state->country, $keptPhone->phone),
                ]],
                'addresses' => [[
                    'id' => $keptAddress->id,
                    ...$this->addressPayload($state, $keptAddress->city),
                ]],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.phones')
            ->assertJsonPath('data.phones.0.id', $keptPhone->id)
            ->assertJsonCount(1, 'data.addresses')
            ->assertJsonPath('data.addresses.0.id', $keptAddress->id);

        $this->assertSoftDeleted($removedPhone);
        $this->assertSoftDeleted('contact_address', ['address_id' => $removedAddress->id]);
    }

    public function test_it_restores_a_previously_detached_address(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $state = State::factory()->create();
        $contact = $this->createContactWithRelations($actor, $state);
        $address = $contact->addresses->first();

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$contact->id}", ['addresses' => []])
            ->assertOk()
            ->assertJsonPath('data.addresses', []);

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$contact->id}", [
                'addresses' => [[
                    'id' => $address->id,
                    ...$this->addressPayload($state, $address->city),
                ]],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.addresses')
            ->assertJsonPath('data.addresses.0.id', $address->id);
    }

    public function test_it_soft_deletes_a_contact_and_hides_it_from_show(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $state = State::factory()->create();
        $contact = $this->createContactWithRelations($actor, $state);
        $phone = $contact->phones->first();
        $event = Event::query()->create([
            'slug' => 'EV-2026-000001',
            'contact_id' => $contact->id,
            'name' => 'Kickoff',
            'event_type_id' => EventType::query()->where('code', 'meeting')->value('id'),
            'status_id' => Status::query()->where('code', 'EV_PENDING')->value('id'),
            'start_at' => now(),
            'user_id' => $actor->id,
        ]);

        $this->actingAsApi($actor)
            ->deleteJson("/api/contact/{$contact->id}", ['reason' => 'Duplicated record'])
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->assertSoftDeleted($contact);
        $this->assertSoftDeleted($phone);
        $this->assertSame($actor->id, $contact->fresh()->updated_by);
        $this->assertSame($actor->id, $phone->fresh()->updated_by);
        $this->assertSame(0, $contact->addresses()->count());
        $this->assertSoftDeleted('events', ['id' => $event->id, 'deleted_reason' => 'Duplicated record']);

        $this->actingAsApi($actor)
            ->getJson("/api/contact/{$contact->id}")
            ->assertNotFound();
    }

    private function createContactWithRelations(User $actor, State $state): Contact
    {
        $response = $this->actingAsApi($actor)->postJson('/api/contact', [
            ...$this->requiredContactPayload('company'),
            'name' => 'Acme',
            'phones' => [
                $this->phonePayload($state->country, '1111111111'),
                $this->phonePayload($state->country, '2222222222'),
            ],
            'addresses' => [
                $this->addressPayload($state, 'Austin'),
                $this->addressPayload($state, 'Dallas'),
            ],
        ]);

        $response->assertCreated();

        return Contact::query()->findOrFail($response->json('data.id'));
    }

    public function test_create_requires_country_business_and_contact_method(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($actor)
            ->postJson('/api/contact', ['name' => 'Acme', 'type' => 'company'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['country_id', 'contact_business_id', 'contact_method']);
    }

    public function test_it_rejects_a_business_that_does_not_match_country_or_type(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();
        $usa = Country::query()->where('slug', 'US')->firstOrFail();
        $mxPerson = ContactBusiness::query()
            ->where('country_id', $mexico->id)
            ->where('type', 'person')
            ->firstOrFail();

        $this->actingAsApi($actor)
            ->postJson('/api/contact', [
                'name' => 'Acme',
                'type' => 'company',
                'country_id' => $usa->id,
                'contact_business_id' => $mxPerson->id,
                'contact_method' => 'email',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_business_id']);
    }

    public function test_list_and_detail_expose_catalog_fields(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->company()->create(['user_id' => $actor->id]);
        $token = $actor->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/contacts')
            ->assertOk()
            ->assertJsonPath('data.0.country_id', $contact->country_id)
            ->assertJsonPath('data.0.contact_business_id', $contact->contact_business_id)
            ->assertJsonPath('data.0.business.id', $contact->contact_business_id)
            ->assertJsonPath('data.0.status.code', 'CN_NEW');

        $this->withToken($token)
            ->getJson("/api/contact/{$contact->id}")
            ->assertOk()
            ->assertJsonPath('data.language', 'English')
            ->assertJsonPath('data.business.slug', $contact->business->slug)
            ->assertJsonPath('data.status.code', 'CN_NEW');
    }

    public function test_it_stores_updates_and_exposes_the_contact_origin(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $web = ContactOrigin::query()->where('code', 'web')->firstOrFail();
        $event = ContactOrigin::query()->where('code', 'event')->firstOrFail();

        $id = $this->actingAsApi($actor)->postJson('/api/contact', [
            ...$this->requiredContactPayload('person'),
            'contact_origin_id' => $web->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.contact_origin_id', $web->id)
            ->assertJsonPath('data.contact_origin.code', 'web')
            ->json('data.id');

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$id}", ['contact_origin_id' => $event->id])
            ->assertOk()
            ->assertJsonPath('data.contact_origin.name_spanish', 'Evento');

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$id}", ['contact_origin_id' => null])
            ->assertOk()
            ->assertJsonPath('data.contact_origin_id', null);

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$id}", ['contact_origin_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_origin_id']);
    }

    public function test_it_keeps_a_single_main_phone_and_address(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $state = State::factory()->create();
        $country = $state->country;

        $created = $this->actingAsApi($actor)->postJson('/api/contact', [
            ...$this->requiredContactPayload('company'),
            'name' => 'Acme',
            'phones' => [
                $this->phonePayload($country, '1111111111') + ['main' => true],
                $this->phonePayload($country, '2222222222') + ['main' => true],
            ],
            'addresses' => [
                $this->addressPayload($state, 'Austin') + ['main' => false],
                $this->addressPayload($state, 'Dallas') + ['main' => true],
            ],
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.phones.0.main', false)
            ->assertJsonPath('data.phones.1.main', true)
            ->assertJsonPath('data.addresses.0.main', false)
            ->assertJsonPath('data.addresses.1.main', true);

        $contactId = $created->json('data.id');
        $firstPhoneId = $created->json('data.phones.0.id');
        $secondPhoneId = $created->json('data.phones.1.id');
        $firstAddressId = $created->json('data.addresses.0.id');
        $secondAddressId = $created->json('data.addresses.1.id');

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$contactId}", [
                'phones' => [
                    $this->phonePayload($country, '1111111111') + ['id' => $firstPhoneId, 'main' => true],
                    $this->phonePayload($country, '2222222222') + ['id' => $secondPhoneId, 'main' => false],
                ],
                'addresses' => [
                    $this->addressPayload($state, 'Austin') + ['id' => $firstAddressId, 'main' => true],
                    $this->addressPayload($state, 'Dallas') + ['id' => $secondAddressId, 'main' => false],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.phones.0.main', true)
            ->assertJsonPath('data.phones.1.main', false)
            ->assertJsonPath('data.addresses.0.main', true)
            ->assertJsonPath('data.addresses.1.main', false);
    }

    public function test_it_links_and_creates_related_contacts(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $existing = Contact::factory()->person()->create(['user_id' => $actor->id, 'name' => 'Pat']);

        $response = $this->actingAsApi($actor)->postJson('/api/contact', [
            ...$this->requiredContactPayload('company'),
            'name' => 'Acme',
            'contacts' => [
                ['id' => $existing->id],
                ['name' => 'Ada', 'type' => 'person', 'email' => 'ada@acme.com', 'job_title' => 'Engineer'],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonCount(2, 'data.contacts');

        $companyId = $response->json('data.id');
        $names = collect($response->json('data.contacts'))->pluck('name')->sort()->values();

        $this->assertSame(['Ada', 'Pat'], $names->all());
        $this->assertSame($companyId, $existing->fresh()->company_contact_id);

        $created = Contact::query()->where('name', 'Ada')->first();
        $this->assertNotNull($created);
        $this->assertSame($companyId, $created->company_contact_id);
        $this->assertSame('ada@acme.com', $created->email);
        $this->assertSame(Contact::query()->find($companyId)->country_id, $created->country_id);
    }

    public function test_omitted_related_contacts_are_unlinked_not_deleted(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Contact::factory()->company()->create(['user_id' => $actor->id]);
        $kept = Contact::factory()->person()->create([
            'user_id' => $actor->id,
            'company_contact_id' => $company->id,
            'name' => 'Keep',
        ]);
        $dropped = Contact::factory()->person()->create([
            'user_id' => $actor->id,
            'company_contact_id' => $company->id,
            'name' => 'Drop',
        ]);

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$company->id}", [
                'contacts' => [['id' => $kept->id]],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.contacts')
            ->assertJsonPath('data.contacts.0.id', $kept->id);

        $this->assertSame($company->id, $kept->fresh()->company_contact_id);
        $this->assertNull($dropped->fresh()->company_contact_id);
        $this->assertNotSoftDeleted($dropped);
    }

    public function test_empty_related_contacts_unlinks_all(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Contact::factory()->company()->create(['user_id' => $actor->id]);
        $child = Contact::factory()->person()->create([
            'user_id' => $actor->id,
            'company_contact_id' => $company->id,
        ]);

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$company->id}", ['contacts' => []])
            ->assertOk()
            ->assertJsonPath('data.contacts', []);

        $this->assertNull($child->fresh()->company_contact_id);
        $this->assertNotSoftDeleted($child);
    }

    public function test_omitting_contacts_key_does_not_unlink_children(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Contact::factory()->company()->create(['user_id' => $actor->id, 'name' => 'Acme']);
        $child = Contact::factory()->person()->create([
            'user_id' => $actor->id,
            'company_contact_id' => $company->id,
        ]);

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$company->id}", ['name' => 'Acme Updated'])
            ->assertOk()
            ->assertJsonCount(1, 'data.contacts');

        $this->assertSame($company->id, $child->fresh()->company_contact_id);
    }

    public function test_store_attaches_existing_and_new_contact_tags(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $vip = Tag::query()->where('name', 'VIP')->where('type', 'contact')->firstOrFail();
        Tag::query()->create([
            'name' => 'Priority',
            'type' => 'opportunity',
        ]);

        $create = $this->actingAsApi($actor)->postJson('/api/contact', [
            ...$this->requiredContactPayload('person'),
            'name' => 'Tagged person',
            'tags' => ['  vip ', 'VIP', 'Priority'],
        ]);

        $create->assertCreated();
        $contactId = $create->json('data.id');
        $tags = collect($create->json('data.tags'));

        $this->assertCount(2, $tags);
        $this->assertEqualsCanonicalizing(['Priority', 'VIP'], $tags->pluck('name')->all());
        $this->assertSame($vip->id, $tags->firstWhere('name', 'VIP')['id']);
        $this->assertSame('contact', $tags->firstWhere('name', 'Priority')['type']);
        $this->assertArrayNotHasKey('name_spanish', $tags->firstWhere('name', 'Priority'));
        $this->assertSame(1, Tag::query()->where('type', 'contact')->whereRaw('LOWER(name) = ?', ['vip'])->count());
        $this->assertDatabaseHas('tags', [
            'name' => 'Priority',
            'type' => 'contact',
            'created_by' => $actor->id,
        ]);
        $this->assertDatabaseHas('contact_tags', [
            'contact_id' => $contactId,
            'tag_id' => $vip->id,
        ]);

        $this->actingAsApi($actor)
            ->getJson("/api/contact/{$contactId}")
            ->assertOk()
            ->assertJsonPath('data.tags.0.name', 'Priority')
            ->assertJsonPath('data.tags.0.type', 'contact')
            ->assertJsonPath('data.tags.1.name', 'VIP');
    }

    public function test_update_replaces_contact_tags_only_when_the_key_is_present(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $vip = Tag::query()->where('name', 'VIP')->where('type', 'contact')->firstOrFail();
        $partner = Tag::query()->where('name', 'Partner')->where('type', 'contact')->firstOrFail();

        $create = $this->actingAsApi($actor)->postJson('/api/contact', [
            ...$this->requiredContactPayload('company'),
            'name' => 'Tagged company',
            'tags' => ['VIP', 'Partner'],
        ]);

        $contactId = $create->json('data.id');

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$contactId}", ['name' => 'Renamed company'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed company');

        $this->assertDatabaseHas('contact_tags', [
            'contact_id' => $contactId,
            'tag_id' => $vip->id,
        ]);
        $this->assertDatabaseHas('contact_tags', [
            'contact_id' => $contactId,
            'tag_id' => $partner->id,
        ]);

        $replaced = $this->actingAsApi($actor)
            ->putJson("/api/contact/{$contactId}", [
                'tags' => ['Partner'],
            ]);

        $replaced->assertOk();
        $this->assertSame(['Partner'], collect($replaced->json('data.tags'))->pluck('name')->all());
        $this->assertDatabaseMissing('contact_tags', [
            'contact_id' => $contactId,
            'tag_id' => $vip->id,
        ]);
        $this->assertDatabaseHas('contact_tags', [
            'contact_id' => $contactId,
            'tag_id' => $partner->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requiredContactPayload(string $type): array
    {
        $country = Country::query()->where('slug', 'MX')->firstOrFail();
        $business = ContactBusiness::query()
            ->where('country_id', $country->id)
            ->where('type', $type)
            ->firstOrFail();

        return [
            'name' => 'Contact',
            'type' => $type,
            'country_id' => $country->id,
            'contact_business_id' => $business->id,
            'contact_method' => 'email',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function phonePayload(Country $country, string $phone = '5551234567'): array
    {
        return [
            'country_id' => $country->id,
            'phone' => $phone,
            'type' => 'business',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function addressPayload(State $state, string $city = 'Austin'): array
    {
        return [
            'type' => 'work',
            'line_1' => '1 Main St',
            'city' => $city,
            'zip_code' => '78701',
            'country_id' => $state->country_id,
            'state_id' => $state->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
