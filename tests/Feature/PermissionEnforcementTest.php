<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Permission;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_is_forbidden(): void
    {
        $user = User::factory()->create(['role' => 'user', 'language' => Language::English]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/contacts')
            ->assertForbidden()
            ->assertJsonPath('message', 'This action is unauthorized.');
    }

    public function test_direct_permission_allows_the_route(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->grantPermission($user, 'GET_CONTACTS');

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/contacts')
            ->assertOk();
    }

    public function test_customers_permission_loads_the_customers_page_endpoints(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->grantPermission($user, 'GET_CUSTOMERS');
        $token = $user->createToken('api')->plainTextToken;

        // List, its status and business filters, and the related contact options of the detail.
        foreach (['customers', 'statuses/contact', 'catalogs/contact-businesses', 'contacts'] as $uri) {
            $this->withToken($token)->getJson("/api/{$uri}")->assertOk();
        }
    }

    public function test_contact_record_permissions_load_the_contact_statuses(): void
    {
        foreach (['GET_CONTACT_ID', 'POST_CONTACT', 'PUT_CONTACT_ID'] as $slug) {
            $user = User::factory()->create(['role' => 'user']);
            $this->grantPermission($user, $slug);

            // The auth guard keeps the first resolved user; reset it so each token is honored.
            $this->app['auth']->forgetGuards();

            $this->withToken($user->createToken('api')->plainTextToken)
                ->getJson('/api/statuses/contact')
                ->assertOk();
        }
    }

    public function test_customer_editor_without_users_permission_cannot_list_users(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->grantPermission($user, 'GET_CUSTOMERS', 'GET_CONTACT_ID', 'POST_CONTACT', 'PUT_CONTACT_ID');

        // Owner selectors fall back to the current owner; the users directory stays behind GET_USERS.
        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/users')
            ->assertForbidden();
    }

    public function test_profile_permission_allows_the_route(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/contacts')
            ->assertOk();
    }

    public function test_admin_role_without_profile_is_forbidden(): void
    {
        $admin = User::factory()->withoutAdminProfile()->create(['role' => 'admin']);

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->getJson('/api/contacts')
            ->assertForbidden();
    }

    public function test_session_routes_do_not_require_a_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')->assertOk();
        $this->withToken($token)->postJson('/api/logout')->assertOk();
    }

    public function test_skip_if_self_allows_own_password_without_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->putJson("/api/user/{$user->id}/password", [
                'old_password' => 'test',
                'new_password' => 'Kx9mP2vLqW8n',
                'confirm_password' => 'Kx9mP2vLqW8n',
            ])
            ->assertOk();
    }

    public function test_changing_another_user_password_requires_permission(): void
    {
        $actor = User::factory()->create(['role' => 'user']);
        $target = User::factory()->create();

        $this->withToken($actor->createToken('api')->plainTextToken)
            ->putJson("/api/user/{$target->id}/password", [
                'old_password' => 'test',
                'new_password' => 'Kx9mP2vLqW8n',
                'confirm_password' => 'Kx9mP2vLqW8n',
            ])
            ->assertForbidden();
    }

    public function test_login_and_me_return_effective_permission_slugs(): void
    {
        $user = User::factory()->create(['role' => 'user', 'login' => 'jane', 'password' => 'test']);
        $this->grantPermission($user, 'GET_CONTACTS');

        $login = $this->postJson('/api/login', [
            'login' => 'jane',
            'password' => 'test',
        ]);

        $login->assertOk()
            ->assertJsonPath('user.permissions.0', 'GET_CONTACTS');

        $this->withToken($login->json('token'))
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.permissions.0', 'GET_CONTACTS');
    }

    public function test_admin_login_includes_catalog_slugs(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'login' => 'boss', 'password' => 'test']);
        $catalogCount = Permission::query()->count();

        $this->postJson('/api/login', [
            'login' => 'boss',
            'password' => 'test',
        ])
            ->assertOk()
            ->assertJsonCount($catalogCount, 'user.permissions');
    }

    public function test_profile_and_direct_permissions_are_merged_on_me(): void
    {
        $profile = Profile::factory()->create();
        $extra = Permission::query()->where('slug', 'GET_CUSTOMERS')->firstOrFail();
        $profile->permissions()->sync(
            Permission::query()->where('slug', 'GET_CONTACTS')->pluck('id')
        );

        $user = User::factory()->create(['role' => 'user']);
        $user->profiles()->sync([$profile->id]);
        $user->permissions()->sync([$extra->id]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.permissions', ['GET_CONTACTS', 'GET_CUSTOMERS']);
    }
}
