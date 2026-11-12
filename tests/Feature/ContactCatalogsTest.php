<?php

namespace Tests\Feature;

use App\Models\ContactBusiness;
use App\Models\ContactOrigin;
use App\Models\Country;
use App\Models\Currency;
use App\Models\EventType;
use App\Models\LostReason;
use App\Models\PaymentMethod;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactCatalogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_catalogs_exist_after_migrate_without_seeding(): void
    {
        $this->assertSame(2, Country::query()->count());
        $this->assertTrue(Country::query()->where('slug', 'MX')->exists());
        $this->assertTrue(Country::query()->where('slug', 'US')->exists());
        $this->assertSame(36, Status::query()->count());
        $this->assertSame(6, EventType::query()->count());
        $this->assertSame(2, Currency::query()->count());
        $this->assertSame(7, ContactOrigin::query()->count());
        $this->assertSame(6, LostReason::query()->count());
        $this->assertSame(4, PaymentMethod::query()->count());
        $this->assertSame(2, Tax::query()->count());
        $this->assertTrue(Country::query()->where('slug', 'MX')->whereNotNull('currency_id')->exists());
        $this->assertSame(10, ContactBusiness::query()->count());
        $this->assertSame(3, ContactBusiness::query()->whereHas('country', fn ($query) => $query->where('slug', 'MX'))->count());
        $this->assertSame(7, ContactBusiness::query()->whereHas('country', fn ($query) => $query->where('slug', 'US'))->count());
    }

    public function test_catalog_routes_require_authentication(): void
    {
        $this->getJson('/api/catalogs/contact-businesses')->assertUnauthorized();
        $this->getJson('/api/statuses')->assertUnauthorized();
        $this->getJson('/api/statuses/contact')->assertUnauthorized();
    }

    public function test_it_lists_contact_businesses_filtered_by_country_and_type(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/catalogs/contact-businesses?filter[country_id]='.$mexico->id.'&filter[type]=person');

        $response->assertOk()
            ->assertJsonMissingPath('meta')
            ->assertJsonCount(2, 'data');

        foreach ($response->json('data') as $row) {
            $this->assertSame($mexico->id, $row['country_id']);
            $this->assertSame('person', $row['type']);
        }
    }

    public function test_it_lists_statuses_by_type_without_pagination(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/statuses/contact');

        $response->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0.code', 'CN_NEW')
            ->assertJsonPath('data.0.order', 1)
            ->assertJsonPath('data.0.color', '#3B82F6')
            ->assertJsonPath('data.0.type', 'contact')
            ->assertJsonPath('data.0.status', 'draft')
            ->assertJsonPath('data.5.code', 'CN_CLIENT')
            ->assertJsonPath('data.5.status', 'completed');
    }

    public function test_it_lists_statuses_paginated_for_administration(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/statuses');

        $response->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.code', 'CN_NEW')
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 36);
    }
}
