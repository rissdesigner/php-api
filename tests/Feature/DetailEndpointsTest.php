<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Event;
use App\Models\EventType;
use App\Models\State;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DetailEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_detail_routes_require_authentication(): void
    {
        $this->getJson('/api/contact/1')->assertUnauthorized();
        $this->getJson('/api/user/1')->assertUnauthorized();
    }

    public function test_detail_routes_return_not_found_for_missing_ids(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/contact/999')->assertNotFound();
        $this->withToken($token)->getJson('/api/user/999')->assertNotFound();
    }

    public function test_detail_routes_return_not_found_for_non_numeric_ids(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/contact/abc')->assertNotFound();
        $this->withToken($token)->getJson('/api/user/abc')->assertNotFound();
    }

    public function test_contact_detail_returns_relations_as_arrays(): void
    {
        $user = User::factory()->create(['login' => 'owner', 'name' => 'Owner', 'role' => 'admin']);
        $company = Contact::factory()->company()->create([
            'user_id' => $user->id,
            'name' => 'Acme Inc',
        ]);
        $child = Contact::factory()->person()->create([
            'user_id' => $user->id,
            'company_contact_id' => $company->id,
            'name' => 'Jane Doe',
        ]);
        $phone = ContactPhone::factory()->create([
            'contact_id' => $company->id,
            'phone' => '5551234567',
        ]);
        $address = Address::factory()->create(['city' => 'Austin']);
        $company->addresses()->attach($address->id);

        $event = Event::query()->create([
            'slug' => 'EV-2026-000001',
            'contact_id' => $company->id,
            'name' => 'Kickoff',
            'event_type_id' => EventType::query()->where('code', 'meeting')->value('id'),
            'status_id' => Status::query()->where('code', 'EV_PENDING')->value('id'),
            'start_at' => now(),
            'user_id' => $user->id,
        ]);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson("/api/contact/{$company->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $company->id)
            ->assertJsonPath('data.name', 'Acme Inc')
            ->assertJsonPath('data.user_login', 'owner')
            ->assertJsonPath('data.user_name', 'Owner')
            ->assertJsonPath('data.company_contact_id', null)
            ->assertJsonPath('data.company_name', null)
            ->assertJsonCount(1, 'data.phones')
            ->assertJsonPath('data.phones.0.id', $phone->id)
            ->assertJsonPath('data.phones.0.phone', '5551234567')
            ->assertJsonPath('data.phones.0.country.id', $phone->country_id)
            ->assertJsonPath('data.phones.0.country.slug', $phone->country->slug)
            ->assertJsonPath('data.deleted_at', null)
            ->assertJsonCount(1, 'data.addresses')
            ->assertJsonPath('data.addresses.0.id', $address->id)
            ->assertJsonPath('data.addresses.0.city', 'Austin')
            ->assertJsonStructure([
                'data' => [
                    'addresses' => [
                        ['id', 'line_1', 'country' => ['id', 'name'], 'state' => ['id', 'name']],
                    ],
                ],
            ])
            ->assertJsonCount(1, 'data.contacts')
            ->assertJsonPath('data.contacts.0.id', $child->id)
            ->assertJsonPath('data.contacts.0.name', 'Jane Doe')
            ->assertJsonMissingPath('data.contacts.0.phones')
            ->assertJsonCount(1, 'data.events')
            ->assertJsonPath('data.events.0.id', $event->id)
            ->assertJsonPath('data.events.0.contact_id', $company->id);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson("/api/contact/{$child->id}")
            ->assertOk()
            ->assertJsonPath('data.company_contact_id', $company->id)
            ->assertJsonPath('data.company_name', 'Acme Inc');
    }

    public function test_contact_detail_returns_empty_relation_arrays(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $user->id]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson("/api/contact/{$contact->id}")
            ->assertOk()
            ->assertJsonPath('data.phones', [])
            ->assertJsonPath('data.addresses', [])
            ->assertJsonPath('data.contacts', [])
            ->assertJsonPath('data.events', []);
    }

    public function test_user_detail_hides_password_and_returns_address_array(): void
    {
        $state = State::factory()->create(['name' => 'Texas']);
        $state->country->update(['name' => 'United States']);
        $address = Address::factory()->create([
            'country_id' => $state->country_id,
            'state_id' => $state->id,
            'city' => 'Austin',
            'line_1' => '1 Main St',
        ]);
        $user = User::factory()->create([
            'address_id' => $address->id,
            'login' => 'alice',
            'light_mode' => true,
            'notes' => 'Internal follow-up.',
            'language' => 'English',
            'job_title' => 'Sales Director',
            'image_profile' => 'profile-images/alice.jpg',
            'role' => 'admin',
        ]);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson("/api/user/{$user->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.login', 'alice')
            ->assertJsonPath('data.light_mode', true)
            ->assertJsonPath('data.notes', 'Internal follow-up.')
            ->assertJsonPath('data.language', 'English')
            ->assertJsonPath('data.job_title', 'Sales Director')
            ->assertJsonPath('data.image_profile', 'profile-images/alice.jpg')
            ->assertJsonPath('data.deleted_at', null)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonCount(1, 'data.address')
            ->assertJsonPath('data.address.0.id', $address->id)
            ->assertJsonPath('data.address.0.city', 'Austin')
            ->assertJsonPath('data.address.0.line_1', '1 Main St')
            ->assertJsonPath('data.address.0.country.name', 'United States')
            ->assertJsonPath('data.address.0.state.name', 'Texas');
    }

    public function test_user_detail_returns_empty_address_array_when_none(): void
    {
        $user = User::factory()->create(['address_id' => null, 'role' => 'admin']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson("/api/user/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.address', [])
            ->assertJsonMissingPath('data.password');
    }
}
