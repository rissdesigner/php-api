<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurrenciesCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_currency_crud_routes_require_authentication(): void
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        $this->getJson('/api/currencies')->assertUnauthorized();
        $this->postJson('/api/currency', [])->assertUnauthorized();
        $this->getJson("/api/currency/{$mxn->id}")->assertUnauthorized();
        $this->putJson("/api/currency/{$mxn->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/currency/{$mxn->id}")->assertUnauthorized();
    }

    public function test_user_without_manage_currencies_cannot_use_currency_crud(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/currencies')->assertForbidden();
        $this->withToken($token)->getJson("/api/currency/{$mxn->id}")->assertForbidden();
        $this->withToken($token)->postJson('/api/currency', [])->assertForbidden();
        $this->withToken($token)->putJson("/api/currency/{$mxn->id}", [])->assertForbidden();
        $this->withToken($token)->deleteJson("/api/currency/{$mxn->id}")->assertForbidden();
    }

    public function test_user_with_manage_currencies_permission_can_manage_currencies(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $permission = Permission::query()->where('slug', 'MANAGE_CURRENCIES')->firstOrFail();
        $user->permissions()->attach($permission);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/currencies')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_it_creates_a_currency(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($actor)->postJson('/api/currency', [
            'slug' => 'EUR',
            'name' => 'EURO',
            'rate' => 19.25,
        ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'EUR')
            ->assertJsonPath('data.name', 'EURO')
            ->assertJsonPath('data.rate', '19.250000');

        $this->assertTrue(Currency::query()->where('slug', 'EUR')->exists());
    }

    public function test_it_rejects_duplicate_slug(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($actor)->postJson('/api/currency', [
            'slug' => 'MXN',
            'name' => 'Otro peso',
            'rate' => 1,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_update_can_change_slug_when_it_stays_unique(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $created = $this->actingAsApi($actor)->postJson('/api/currency', [
            'slug' => 'EUR',
            'name' => 'EURO',
            'rate' => 19.25,
        ])->assertCreated();

        $id = $created->json('data.id');

        $this->actingAsApi($actor)
            ->putJson("/api/currency/{$id}", [
                'name' => 'Euro',
                'slug' => 'EUR',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Euro')
            ->assertJsonPath('data.slug', 'EUR')
            ->assertJsonPath('data.rate', '19.250000');
    }

    public function test_update_rejects_a_slug_used_by_another_currency(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $created = $this->actingAsApi($actor)->postJson('/api/currency', [
            'slug' => 'EUR',
            'name' => 'EURO',
            'rate' => 19.25,
        ])->assertCreated();

        $this->actingAsApi($actor)
            ->putJson('/api/currency/'.$created->json('data.id'), ['slug' => 'USD'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_it_deletes_an_unused_currency(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => 'English']);

        $created = $this->actingAsApi($actor)->postJson('/api/currency', [
            'slug' => 'EUR',
            'name' => 'EURO',
            'rate' => 19.25,
        ])->assertCreated();

        $id = $created->json('data.id');

        $this->actingAsApi($actor)
            ->deleteJson("/api/currency/{$id}")
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->assertDatabaseMissing('currencies', ['id' => $id]);

        $this->actingAsApi($actor)
            ->getJson('/api/currencies?filter[slug]=EUR')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAsApi($actor)
            ->getJson('/api/catalogs/currencies?filter[slug]=EUR')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_it_rejects_deleting_a_currency_in_use(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => 'Spanish']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        $this->actingAsApi($actor)
            ->deleteJson("/api/currency/{$mxn->id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.currency.0', 'Esta moneda no se puede eliminar porque está en uso.');

        $this->assertDatabaseHas('currencies', ['id' => $mxn->id]);
    }

    public function test_paginated_index_respects_per_page(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAsApi($actor)
            ->getJson('/api/currencies?per_page=1&page=1');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.per_page', 1)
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
