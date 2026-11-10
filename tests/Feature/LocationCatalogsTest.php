<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocationCatalogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_location_catalog_routes_require_authentication(): void
    {
        $this->getJson('/api/catalogs/countries')->assertUnauthorized();
        $this->getJson('/api/catalogs/states')->assertUnauthorized();
    }

    public function test_it_lists_countries_ordered_by_name_without_pagination(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/catalogs/countries')
            ->assertOk()
            ->assertJsonMissingPath('meta')
            ->assertJsonMissingPath('links');

        $names = array_column($response->json('data'), 'name');
        $sorted = $names;
        sort($sorted);

        $this->assertSame($sorted, $names);
        $this->assertSame(['id', 'name', 'code', 'calling_code'], array_keys($response->json('data.0')));
    }

    public function test_it_excludes_soft_deleted_countries(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $country = Country::factory()->create(['name' => 'Deletedland']);
        $country->delete();

        $ids = collect(
            $this->withToken($user->createToken('api')->plainTextToken)
                ->getJson('/api/catalogs/countries')
                ->assertOk()
                ->json('data')
        )->pluck('id');

        $this->assertFalse($ids->contains($country->id));
    }

    public function test_states_require_country_id(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/catalogs/states')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter.country_id']);
    }

    public function test_it_lists_states_filtered_by_country(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('code', 'MX')->firstOrFail();
        $usa = Country::query()->where('code', 'US')->firstOrFail();
        State::factory()->create(['country_id' => $mexico->id, 'name' => 'Jalisco']);
        State::factory()->create(['country_id' => $mexico->id, 'name' => 'Aguascalientes']);
        State::factory()->create(['country_id' => $usa->id, 'name' => 'Texas']);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/catalogs/states?filter[country_id]='.$mexico->id)
            ->assertOk()
            ->assertJsonMissingPath('meta');

        $names = array_column($response->json('data'), 'name');
        $sorted = $names;
        sort($sorted);

        $this->assertSame($sorted, $names);
        $this->assertSame(['Aguascalientes', 'Jalisco'], $names);

        foreach ($response->json('data') as $row) {
            $this->assertSame($mexico->id, $row['country_id']);
            $this->assertSame(['id', 'name', 'code', 'country_id'], array_keys($row));
        }
    }

    public function test_it_excludes_soft_deleted_states(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('code', 'MX')->firstOrFail();
        $state = State::factory()->create(['country_id' => $mexico->id, 'name' => 'Gone']);
        $state->delete();

        $ids = collect(
            $this->withToken($user->createToken('api')->plainTextToken)
                ->getJson('/api/catalogs/states?filter[country_id]='.$mexico->id)
                ->assertOk()
                ->json('data')
        )->pluck('id');

        $this->assertFalse($ids->contains($state->id));
    }
}
