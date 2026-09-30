<?php

namespace Tests\Feature;

use App\Models\PermissionRoute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagsTest extends TestCase
{
    use RefreshDatabase;

    public function test_tags_route_requires_authentication(): void
    {
        $this->getJson('/api/tags')->assertUnauthorized();
    }

    public function test_tags_route_requires_opportunities_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->assertTrue(
            PermissionRoute::query()
                ->where('method', 'GET')
                ->where('uri', 'tags')
                ->whereHas('permission', fn ($query) => $query->where('slug', 'GET_OPPORTUNITIES'))
                ->exists()
        );

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/tags')
            ->assertForbidden();
    }

    public function test_tags_can_be_filtered_by_type_and_name(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/tags?filter[type]=opportunity&filter[name]=hot');

        $response->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Hot lead')
            ->assertJsonPath('data.0.name_spanish', 'Lead caliente')
            ->assertJsonPath('data.0.type', 'opportunity');

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/tags?filter[type]=opportunity&filter[name]=caliente')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Hot lead');
    }

    public function test_contact_tags_can_be_filtered_by_type_and_name(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->grantPermission($user, 'GET_CONTACTS');

        $this->assertTrue(
            PermissionRoute::query()
                ->where('method', 'GET')
                ->where('uri', 'tags')
                ->whereHas('permission', fn ($query) => $query->where('slug', 'GET_CONTACTS'))
                ->exists()
        );
        $this->assertTrue(
            PermissionRoute::query()
                ->where('method', 'GET')
                ->where('uri', 'tags')
                ->whereHas('permission', fn ($query) => $query->where('slug', 'GET_CONTACT_ID'))
                ->exists()
        );

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/tags?filter[type]=contact&filter[name]=vip')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'VIP')
            ->assertJsonPath('data.0.name_spanish', 'VIP')
            ->assertJsonPath('data.0.type', 'contact');

        $detailUser = User::factory()->create(['role' => 'user']);
        $this->grantPermission($detailUser, 'GET_CONTACT_ID');

        $this->withToken($detailUser->createToken('api')->plainTextToken)
            ->getJson('/api/tags?filter[type]=contact&filter[name]=partner')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Partner')
            ->assertJsonPath('data.0.type', 'contact');
    }
}
