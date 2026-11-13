<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Permission;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmCatalogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_routes_require_authentication(): void
    {
        $this->getJson('/api/catalogs/currencies')->assertUnauthorized();
        $this->getJson('/api/catalogs/products')->assertUnauthorized();
        $this->getJson('/api/catalogs/taxes')->assertUnauthorized();
        $this->getJson('/api/catalogs/lost-reasons')->assertUnauthorized();
        $this->getJson('/api/catalogs/contact-origins')->assertUnauthorized();
    }

    public function test_catalog_routes_require_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/catalogs/currencies')
            ->assertForbidden();
    }

    public function test_currencies_returns_list(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/catalogs/currencies')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'slug', 'name', 'rate']]]);
    }

    public function test_products_support_name_filter(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        Product::query()->create([
            'type' => 'service',
            'name' => 'Alpha Consulting',
            'slug' => 'alpha-consulting',
            'description' => 'Alpha',
            'currency_id' => $mxn->id,
            'price_unit' => 1000,
        ]);

        Product::query()->create([
            'type' => 'service',
            'name' => 'Beta Support',
            'slug' => 'beta-support',
            'description' => 'Beta',
            'currency_id' => $mxn->id,
            'price_unit' => 500,
        ]);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/catalogs/products?filter[name]=Alpha');

        $response->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('Alpha Consulting', $response->json('data.0.name'));
    }

    public function test_taxes_and_lost_reasons_return_catalog_data(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/catalogs/taxes')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'slug', 'name', 'rate']]]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/catalogs/lost-reasons')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'slug', 'name', 'name_spanish']]]);
    }

    public function test_contact_origins_return_catalog_data(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/catalogs/contact-origins')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'code', 'name', 'name_spanish']]])
            ->assertJsonPath('data.0.code', 'referral');
    }

    public function test_contact_form_permissions_can_read_contact_origins(): void
    {
        foreach (['POST_CONTACT' => 200, 'PUT_CONTACT_ID' => 200, 'GET_CONTACTS' => 403] as $slug => $status) {
            $user = User::factory()->create(['role' => 'user']);
            $user->permissions()->attach(Permission::query()->where('slug', $slug)->firstOrFail());

            // The auth guard keeps the first resolved user; reset it so each token is honored.
            $this->app['auth']->forgetGuards();

            $this->withToken($user->createToken('api')->plainTextToken)
                ->getJson('/api/catalogs/contact-origins')
                ->assertStatus($status);
        }
    }

    public function test_contacts_and_users_support_partial_search_for_forms(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'name' => 'Unique Seller']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/users?filter[name]=Unique')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Unique Seller');
    }
}
