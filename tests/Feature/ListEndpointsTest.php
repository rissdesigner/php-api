<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Country;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_routes_require_authentication(): void
    {
        $this->getJson('/api/contacts')->assertUnauthorized();
        $this->getJson('/api/customers')->assertUnauthorized();
        $this->getJson('/api/users')->assertUnauthorized();
    }

    public function test_contacts_returns_paginated_list_with_summary(): void
    {
        $user = User::factory()->create(['login' => 'owner', 'name' => 'Owner', 'role' => 'admin']);
        Contact::factory()->count(21)->create([
            'user_id' => $user->id,
            'client_at' => null,
        ]);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/contacts');

        $response->assertOk()
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.user_login', 'owner')
            ->assertJsonPath('data.0.user_name', 'Owner')
            ->assertJsonStructure([
                'data' => [
                    [
                        'id',
                        'ref',
                        'name',
                        'user_id',
                        'user_login',
                        'user_name',
                        'company_contact_id',
                        'company_name',
                        'address_name',
                        'phone',
                        'phone_type',
                        'primary_contact_name',
                        'summary' => ['addresses', 'phones', 'pending_events', 'related_contacts'],
                    ],
                ],
            ]);
    }

    public function test_customers_returns_only_contacts_with_client_at(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        Contact::factory()->create(['user_id' => $user->id, 'client_at' => now()]);
        Contact::factory()->create(['user_id' => $user->id, 'client_at' => now()]);
        Contact::factory()->create(['user_id' => $user->id, 'client_at' => null]);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/customers');

        $response->assertOk()->assertJsonCount(2, 'data');

        foreach ($response->json('data') as $row) {
            $this->assertNotNull($row['client_at']);
        }
    }

    public function test_users_hides_password_and_builds_address_name(): void
    {
        $state = State::factory()->create([
            'name' => 'Texas',
        ]);
        $state->country->update(['name' => 'United States']);
        $address = Address::factory()->create([
            'country_id' => $state->country_id,
            'state_id' => $state->id,
            'city' => 'Austin',
            'line_1' => '1 Main St',
        ]);
        $user = User::factory()->create([
            'address_id' => $address->id,
            'light_mode' => true,
            'language' => 'English',
            'job_title' => 'Sales Director',
            'image_profile' => 'profile-images/alice.jpg',
            'notes' => 'Should not appear in the list.',
            'role' => 'admin',
        ]);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/users');

        $response->assertOk()
            ->assertJsonMissingPath('data.0.password')
            ->assertJsonMissingPath('data.0.notes')
            ->assertJsonPath('data.0.light_mode', true)
            ->assertJsonPath('data.0.language', 'English')
            ->assertJsonPath('data.0.job_title', 'Sales Director')
            ->assertJsonPath('data.0.image_profile', 'profile-images/alice.jpg')
            ->assertJsonPath('data.0.address_name', 'United States, Texas, Austin, 1 Main St');
    }

    public function test_contacts_and_customers_return_main_address_name_and_phone(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();
        $state = State::factory()->create([
            'name' => 'Jalisco',
            'country_id' => $mexico->id,
        ]);
        $mexico->update(['name' => 'Mexico']);
        $contact = Contact::factory()->create([
            'user_id' => $user->id,
            'client_at' => now(),
        ]);
        $other = Address::factory()->create([
            'country_id' => $mexico->id,
            'state_id' => $state->id,
            'city' => 'Guadalajara',
            'line_1' => 'Hidden St',
        ]);
        $main = Address::factory()->create([
            'country_id' => $mexico->id,
            'state_id' => $state->id,
            'city' => 'Zapopan',
            'line_1' => '1 Main St',
        ]);
        $contact->addresses()->attach($other->id, ['main' => false]);
        $contact->addresses()->attach($main->id, ['main' => true]);
        ContactPhone::factory()->create([
            'contact_id' => $contact->id,
            'country_id' => $mexico->id,
            'phone' => '1111111111',
            'main' => false,
        ]);
        ContactPhone::factory()->create([
            'contact_id' => $contact->id,
            'country_id' => $mexico->id,
            'phone' => '3345678765',
            'type' => 'business',
            'main' => true,
        ]);

        $token = $user->createToken('api')->plainTextToken;
        $expectedAddress = 'Mexico, Jalisco, Zapopan, 1 Main St';
        $expectedPhone = '(52) 3345678765';

        foreach (['/api/contacts', '/api/customers'] as $uri) {
            $this->withToken($token)
                ->getJson($uri)
                ->assertOk()
                ->assertJsonPath('data.0.address_name', $expectedAddress)
                ->assertJsonPath('data.0.phone', $expectedPhone)
                ->assertJsonPath('data.0.phone_type', 'business');
        }
    }

    public function test_contacts_expose_primary_contact_name_for_companies(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $company = Contact::factory()->company()->create([
            'user_id' => $user->id,
            'name' => 'Acme Corp',
        ]);
        Contact::factory()->person()->create([
            'user_id' => $user->id,
            'company_contact_id' => $company->id,
            'name' => 'Jane Doe',
        ]);
        Contact::factory()->person()->create([
            'user_id' => $user->id,
            'company_contact_id' => $company->id,
            'name' => 'Later Contact',
        ]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/contacts?filter[name]=Acme')
            ->assertOk()
            ->assertJsonPath('data.0.primary_contact_name', 'Jane Doe');
    }
}
