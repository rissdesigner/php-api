<?php

namespace Tests\Feature;

use App\Models\ContactBusiness;
use App\Models\ContactStatus;
use App\Models\Country;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactCatalogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_catalogs_exist_after_migrate_without_seeding(): void
    {
        $this->assertSame(2, Country::query()->count());
        $this->assertTrue(Country::query()->where('code', 'MX')->exists());
        $this->assertTrue(Country::query()->where('code', 'US')->exists());
        $this->assertSame(12, ContactStatus::query()->count());
        $this->assertSame(10, ContactBusiness::query()->count());
        $this->assertSame(3, ContactBusiness::query()->whereHas('country', fn ($query) => $query->where('code', 'MX'))->count());
        $this->assertSame(7, ContactBusiness::query()->whereHas('country', fn ($query) => $query->where('code', 'US'))->count());
    }

    public function test_catalog_routes_require_authentication(): void
    {
        $this->getJson('/api/contact-businesses')->assertUnauthorized();
        $this->getJson('/api/contact-statuses')->assertUnauthorized();
    }

    public function test_it_lists_contact_businesses_filtered_by_country_and_type(): void
    {
        $user = User::factory()->create();
        $mexico = Country::query()->where('code', 'MX')->firstOrFail();

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/contact-businesses?filter[country_id]='.$mexico->id.'&filter[type]=person');

        $response->assertOk()->assertJsonCount(2, 'data');

        foreach ($response->json('data') as $row) {
            $this->assertSame($mexico->id, $row['country_id']);
            $this->assertSame('person', $row['type']);
        }
    }

    public function test_it_lists_contact_statuses_sorted_by_order(): void
    {
        $user = User::factory()->create();

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/contact-statuses');

        $response->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.code', 'new')
            ->assertJsonPath('data.0.order', 1)
            ->assertJsonPath('data.7.code', 'client');
    }
}
