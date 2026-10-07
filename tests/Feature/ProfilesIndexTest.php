<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfilesIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_profiles_default_to_id_descending_and_twenty_per_page(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Profile::factory()->count(20)->create();
        $total = Profile::query()->count();

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/profiles');

        $ids = collect($response->json('data'))->pluck('id')->all();

        $response->assertOk()
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.total', $total)
            ->assertJsonCount(20, 'data');

        $sorted = $ids;
        rsort($sorted);
        $this->assertSame($sorted, $ids);
    }

    public function test_list_item_shape_includes_users_count(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $profile = Profile::factory()->create(['slug' => 'sales', 'name' => 'Sales']);
        $assigned = User::factory()->create();
        $profile->users()->attach($assigned);

        $row = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/profiles?filter[slug]=sales')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'sales')
            ->assertJsonPath('data.0.name', 'Sales')
            ->assertJsonPath('data.0.users_count', 1)
            ->json('data.0');

        $this->assertArrayHasKey('id', $row);
        $this->assertArrayHasKey('description', $row);
        $this->assertArrayHasKey('created_at', $row);
        $this->assertArrayNotHasKey('updated_at', $row);
        $this->assertArrayNotHasKey('users', $row);
        $this->assertArrayNotHasKey('permissions', $row);
    }

    public function test_profiles_can_be_sorted_by_name(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Profile::factory()->create(['name' => 'Zebra']);
        Profile::factory()->create(['name' => 'Alpha']);
        $token = $auth->createToken('api')->plainTextToken;

        $asc = $this->withToken($token)->getJson('/api/profiles?sort=name');
        $desc = $this->withToken($token)->getJson('/api/profiles?sort=-name');

        $asc->assertOk();
        $desc->assertOk();

        $this->assertSame(['Admin', 'Alpha', 'Zebra'], collect($asc->json('data'))->pluck('name')->all());
        $this->assertSame(['Zebra', 'Alpha', 'Admin'], collect($desc->json('data'))->pluck('name')->all());
    }

    public function test_profiles_can_be_sorted_and_filtered_by_users_count(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        $empty = Profile::factory()->create(['slug' => 'empty']);
        $busy = Profile::factory()->create(['slug' => 'busy']);
        $busy->users()->attach(User::factory()->create());
        $token = $auth->createToken('api')->plainTextToken;

        $zeroIds = collect(
            $this->withToken($token)
                ->getJson('/api/profiles?filter[users_count]=0')
                ->assertOk()
                ->json('data')
        )->pluck('id');
        $this->assertTrue($zeroIds->contains($empty->id));
        $this->assertFalse($zeroIds->contains($busy->id));

        $sorted = $this->withToken($token)
            ->getJson('/api/profiles?sort=-users_count&per_page=100')
            ->assertOk()
            ->json('data');

        $this->assertTrue($sorted[0]['users_count'] >= $sorted[1]['users_count']);
    }

    public function test_soft_deleted_profiles_are_excluded(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        $profile = Profile::factory()->create(['slug' => 'gone']);
        $profile->delete();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/profiles?filter[slug]=gone')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_profiles_reject_disallowed_sort_columns(): void
    {
        $user = User::factory()->create();
        $this->grantPermission($user, 'GET_PROFILES');
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/profiles?sort=updated_at')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/profiles?filter[updated_at]=2026-01-01')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/profiles?per_page=1001')->assertUnprocessable();
    }
}
