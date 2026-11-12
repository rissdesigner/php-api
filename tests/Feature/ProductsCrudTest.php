<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Tag;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductsCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_crud_routes_require_authentication(): void
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = Product::query()->create([
            'type' => 'product',
            'name' => 'Auth probe',
            'slug' => 'auth-probe',
            'currency_id' => $mxn->id,
            'price_unit' => 1,
        ]);

        $this->getJson('/api/products')->assertUnauthorized();
        $this->postJson('/api/product', [])->assertUnauthorized();
        $this->getJson("/api/product/{$product->id}")->assertUnauthorized();
        $this->putJson("/api/product/{$product->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/product/{$product->id}")->assertUnauthorized();
    }

    public function test_user_without_manage_products_cannot_use_product_crud(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = Product::query()->create([
            'type' => 'product',
            'name' => 'Forbidden probe',
            'slug' => 'forbidden-probe',
            'currency_id' => $mxn->id,
            'price_unit' => 1,
        ]);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/products')->assertForbidden();
        $this->withToken($token)->getJson("/api/product/{$product->id}")->assertForbidden();
        $this->withToken($token)->postJson('/api/product', [])->assertForbidden();
        $this->withToken($token)->putJson("/api/product/{$product->id}", [])->assertForbidden();
        $this->withToken($token)->deleteJson("/api/product/{$product->id}")->assertForbidden();
    }

    public function test_user_with_manage_products_permission_can_manage_products(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $permission = Permission::query()->where('slug', 'MANAGE_PRODUCTS')->firstOrFail();
        $user->permissions()->attach($permission);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/products')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_it_creates_a_product_with_taxes_and_tags(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $tax = Tax::query()->firstOrFail();

        $response = $this->actingAsApi($actor)->postJson('/api/product', [
            'type' => 'service',
            'name' => 'Premium Support',
            'slug' => 'premium-support',
            'description' => '24/7 support',
            'currency_id' => $mxn->id,
            'price_unit' => 1500,
            'tax_ids' => [$tax->id],
            'tags' => ['SaaS', 'Recurring'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.slug', 'premium-support')
            ->assertJsonPath('data.type', 'service')
            ->assertJsonPath('data.price_unit', '1500.00')
            ->assertJsonPath('data.taxes.0.id', $tax->id)
            ->assertJsonCount(2, 'data.tags');

        $product = Product::query()->where('slug', 'premium-support')->firstOrFail();
        $this->assertSame(1, $product->taxes()->count());
        $this->assertSame(2, $product->tags()->count());
        $this->assertTrue(Tag::query()->where('type', 'product')->where('name', 'SaaS')->exists());
    }

    public function test_it_rejects_duplicate_slug(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        Product::query()->create([
            'type' => 'product',
            'name' => 'Existing',
            'slug' => 'existing-product',
            'currency_id' => $mxn->id,
            'price_unit' => 10,
        ]);

        $this->actingAsApi($actor)->postJson('/api/product', [
            'type' => 'product',
            'name' => 'Other',
            'slug' => 'existing-product',
            'currency_id' => $mxn->id,
            'price_unit' => 20,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_it_rejects_invalid_product_type(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        $this->actingAsApi($actor)->postJson('/api/product', [
            'type' => 'subscription',
            'name' => 'Bad',
            'slug' => 'bad-product',
            'currency_id' => $mxn->id,
            'price_unit' => 10,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);
    }

    public function test_partial_update_keeps_relations_when_omitted(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $tax = Tax::query()->firstOrFail();

        $created = $this->actingAsApi($actor)->postJson('/api/product', [
            'type' => 'product',
            'name' => 'Widget',
            'slug' => 'widget',
            'currency_id' => $mxn->id,
            'price_unit' => 99,
            'tax_ids' => [$tax->id],
            'tags' => ['Hardware'],
        ])->assertCreated();

        $id = $created->json('data.id');

        $this->actingAsApi($actor)
            ->putJson("/api/product/{$id}", ['name' => 'Widget Pro'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Widget Pro')
            ->assertJsonPath('data.slug', 'widget')
            ->assertJsonCount(1, 'data.taxes')
            ->assertJsonCount(1, 'data.tags');
    }

    public function test_empty_relation_arrays_clear_tags_and_taxes(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $tax = Tax::query()->firstOrFail();

        $created = $this->actingAsApi($actor)->postJson('/api/product', [
            'type' => 'product',
            'name' => 'Clearable',
            'slug' => 'clearable',
            'currency_id' => $mxn->id,
            'price_unit' => 50,
            'tax_ids' => [$tax->id],
            'tags' => ['Temp'],
        ])->assertCreated();

        $id = $created->json('data.id');

        $this->actingAsApi($actor)
            ->putJson("/api/product/{$id}", ['tags' => [], 'tax_ids' => []])
            ->assertOk()
            ->assertJsonCount(0, 'data.taxes')
            ->assertJsonCount(0, 'data.tags');

        $product = Product::query()->findOrFail($id);
        $this->assertSame(0, $product->taxes()->count());
        $this->assertSame(0, $product->tags()->count());
    }

    public function test_it_soft_deletes_and_hides_product_from_both_lists(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => 'English']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        $created = $this->actingAsApi($actor)->postJson('/api/product', [
            'type' => 'service',
            'name' => 'Gone Soon',
            'slug' => 'gone-soon',
            'currency_id' => $mxn->id,
            'price_unit' => 1,
        ])->assertCreated();

        $id = $created->json('data.id');

        $this->actingAsApi($actor)
            ->deleteJson("/api/product/{$id}")
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->assertSoftDeleted('products', ['id' => $id]);

        $this->actingAsApi($actor)
            ->getJson('/api/products?filter[slug]=gone-soon')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAsApi($actor)
            ->getJson('/api/catalogs/products?filter[slug]=gone-soon')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_index_filters_by_price_unit_and_currency(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $usd = Currency::query()->where('slug', 'USD')->firstOrFail();

        Product::query()->create([
            'type' => 'product',
            'name' => 'Filter MXN',
            'slug' => 'filter-mxn',
            'currency_id' => $mxn->id,
            'price_unit' => 1234.56,
        ]);
        Product::query()->create([
            'type' => 'service',
            'name' => 'Filter USD',
            'slug' => 'filter-usd',
            'currency_id' => $usd->id,
            'price_unit' => 99,
        ]);

        $this->actingAsApi($actor)
            ->getJson('/api/products?filter[price_unit]=1234')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'filter-mxn');

        $this->actingAsApi($actor)
            ->getJson('/api/products?filter[currency_id]='.$usd->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'filter-usd');
    }

    public function test_index_filters_by_one_or_several_types(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        foreach (['product', 'service'] as $type) {
            Product::query()->create([
                'type' => $type,
                'name' => "Typed {$type}",
                'slug' => "typed-{$type}",
                'currency_id' => $mxn->id,
                'price_unit' => 10,
            ]);
        }

        $this->actingAsApi($actor)
            ->getJson('/api/products?filter[name]=Typed&filter[type]=service')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'typed-service');

        $this->actingAsApi($actor)
            ->getJson('/api/products?filter[name]=Typed&filter[type]=product,service')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAsApi($actor)
            ->getJson('/api/products?filter[type]=product,subscription')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter.type']);
    }

    public function test_paginated_index_respects_per_page(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        foreach (range(1, 3) as $index) {
            Product::query()->create([
                'type' => 'product',
                'name' => "Paged {$index}",
                'slug' => "paged-{$index}",
                'currency_id' => $mxn->id,
                'price_unit' => $index,
            ]);
        }

        $response = $this->actingAsApi($actor)
            ->getJson('/api/products?filter[name]=Paged&per_page=2&page=1');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 1);
    }

    /**
     * @return $this
     */
    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
