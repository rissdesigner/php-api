<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Permission;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionsCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_routes_require_authentication(): void
    {
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();
        $user = User::factory()->create();
        $profile = Profile::factory()->create();

        $this->getJson("/api/permission/{$permission->id}")->assertUnauthorized();
        $this->postJson("/api/permission/{$permission->id}/users", ['user_id' => $user->id])->assertUnauthorized();
        $this->deleteJson("/api/permission/{$permission->id}/users/{$user->id}")->assertUnauthorized();
        $this->postJson("/api/permission/{$permission->id}/profiles", ['profile_id' => $profile->id])->assertUnauthorized();
        $this->deleteJson("/api/permission/{$permission->id}/profiles/{$profile->id}")->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_manage_permission_assignments(): void
    {
        $actor = User::factory()->create(['role' => 'user']);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();
        $user = User::factory()->create();
        $token = $actor->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson("/api/permission/{$permission->id}")->assertForbidden();
        $this->withToken($token)
            ->postJson("/api/permission/{$permission->id}/users", ['user_id' => $user->id])
            ->assertForbidden();
    }

    public function test_detail_includes_direct_users_and_profiles_only(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::factory()->create([
            'name' => 'View contacts',
            'name_es' => 'Ver contactos',
            'description' => 'View the contacts list.',
            'description_es' => 'Ver el listado de contactos.',
        ]);
        $directUser = User::factory()->create([
            'name' => 'Direct User',
            'login' => 'directu',
            'job_title' => 'Analyst',
        ]);
        $profileUser = User::factory()->create(['name' => 'Via Profile']);
        $profile = Profile::factory()->create([
            'slug' => 'sales',
            'name' => 'Sales',
            'description' => 'Sales access',
        ]);

        $permission->users()->attach($directUser);
        $profile->permissions()->sync([$permission->id]);
        $profileUser->profiles()->sync([$profile->id]);

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson("/api/permission/{$permission->id}");

        $row = $response->assertOk()
            ->assertJsonPath('data.id', $permission->id)
            ->assertJsonPath('data.name', 'View contacts')
            ->assertJsonPath('data.users_count', 1)
            ->assertJsonCount(1, 'data.users')
            ->assertJsonPath('data.users.0.id', $directUser->id)
            ->assertJsonPath('data.users.0.login', 'directu')
            ->assertJsonPath('data.users.0.job_title', 'Analyst')
            ->assertJsonCount(1, 'data.profiles')
            ->assertJsonPath('data.profiles.0.slug', 'sales')
            ->assertJsonPath('data.profiles.0.description', 'Sales access')
            ->json('data');

        $this->assertArrayHasKey('updated_at', $row);
        $this->assertArrayNotHasKey('name_es', $row);
        $this->assertSame(
            ['id', 'name', 'login', 'email', 'role', 'job_title'],
            array_keys($row['users'][0])
        );
        $this->assertSame(
            ['id', 'slug', 'name', 'description'],
            array_keys($row['profiles'][0])
        );
        $this->assertSame([], $row['routes']);
        $this->assertFalse(collect($row['users'])->contains(fn (array $user): bool => $user['id'] === $profileUser->id));
    }

    public function test_detail_includes_permission_routes(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_USERS')->firstOrFail();

        $row = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson("/api/permission/{$permission->id}")
            ->assertOk()
            ->json('data');

        $this->assertNotEmpty($row['routes']);
        $this->assertSame(
            ['id', 'method', 'url', 'skip_if_self', 'created_at'],
            array_keys($row['routes'][0])
        );
        $this->assertContains($row['routes'][0]['method'], ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']);
        $this->assertStringStartsWith('/', $row['routes'][0]['url']);
        $this->assertIsBool($row['routes'][0]['skip_if_self']);
        $this->assertNotEmpty($row['routes'][0]['created_at']);

        $urls = collect($row['routes'])->pluck('url')->all();
        $this->assertContains('/users', $urls);
        $this->assertContains('/users/logins', $urls);

        $sorted = $row['routes'];
        usort($sorted, fn (array $a, array $b): int => [$a['method'], $a['url']] <=> [$b['method'], $b['url']]);
        $this->assertSame($sorted, $row['routes']);
    }

    public function test_spanish_detail_uses_localized_fields(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson("/api/permission/{$permission->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Ver contactos')
            ->assertJsonPath('data.group', 'Contactos')
            ->assertJsonPath('data.description', 'Ver el listado de contactos.');
    }

    public function test_it_attaches_and_detaches_a_user(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_CUSTOMERS')->firstOrFail();
        $user = User::factory()->create(['name' => 'Assigned']);
        $token = $auth->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/permission/{$permission->id}/users", ['user_id' => $user->id])
            ->assertOk()
            ->assertJsonPath('data.users_count', 1)
            ->assertJsonPath('data.users.0.id', $user->id)
            // Routes are sorted by method and URI, and the permission also reads catalogs listed before it.
            ->assertJsonFragment(['method' => 'GET', 'url' => '/customers']);

        $this->assertDatabaseHas('permission_user', [
            'permission_id' => $permission->id,
            'user_id' => $user->id,
        ]);

        $this->withToken($token)
            ->deleteJson("/api/permission/{$permission->id}/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.users_count', 0)
            ->assertJsonPath('data.users', []);

        $this->assertDatabaseMissing('permission_user', [
            'permission_id' => $permission->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_it_rejects_duplicate_user_assignment(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_CUSTOMERS')->firstOrFail();
        $user = User::factory()->create();
        $permission->users()->attach($user);

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson("/api/permission/{$permission->id}/users", ['user_id' => $user->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'This permission is already assigned to the user.');
    }

    public function test_duplicate_user_assignment_message_is_spanish(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);
        $permission = Permission::query()->where('slug', 'GET_CUSTOMERS')->firstOrFail();
        $user = User::factory()->create();
        $permission->users()->attach($user);

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson("/api/permission/{$permission->id}/users", ['user_id' => $user->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'Este permiso ya está asignado al usuario.');
    }

    public function test_it_attaches_and_detaches_a_profile(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::factory()->create();
        $profile = Profile::factory()->create(['name' => 'Sales']);
        $token = $auth->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/permission/{$permission->id}/profiles", ['profile_id' => $profile->id])
            ->assertOk()
            ->assertJsonPath('data.profiles.0.id', $profile->id);

        $this->assertDatabaseHas('permission_profile', [
            'permission_id' => $permission->id,
            'profile_id' => $profile->id,
        ]);

        $this->withToken($token)
            ->deleteJson("/api/permission/{$permission->id}/profiles/{$profile->id}")
            ->assertOk()
            ->assertJsonPath('data.profiles', []);

        $this->assertDatabaseMissing('permission_profile', [
            'permission_id' => $permission->id,
            'profile_id' => $profile->id,
        ]);
    }

    public function test_it_rejects_duplicate_profile_assignment(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::factory()->create();
        $profile = Profile::factory()->create();
        $permission->profiles()->attach($profile);

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson("/api/permission/{$permission->id}/profiles", ['profile_id' => $profile->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.profile_id.0', 'This permission is already assigned to the profile.');
    }

    public function test_it_rejects_attaching_the_admin_profile(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_CUSTOMERS')->firstOrFail();
        $adminProfile = Profile::query()->where('slug', Profile::ADMIN_SLUG)->firstOrFail();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson("/api/permission/{$permission->id}/profiles", ['profile_id' => $adminProfile->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.profile_id.0', 'Permissions cannot be assigned to the Admin profile.');
    }

    public function test_it_rejects_detaching_the_admin_profile(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_CUSTOMERS')->firstOrFail();
        $adminProfile = Profile::query()->where('slug', Profile::ADMIN_SLUG)->firstOrFail();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->deleteJson("/api/permission/{$permission->id}/profiles/{$adminProfile->id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.profile.0', 'Permissions cannot be removed from the Admin profile.');
    }

    public function test_admin_profile_assignment_messages_are_spanish(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);
        $permission = Permission::query()->where('slug', 'GET_CUSTOMERS')->firstOrFail();
        $adminProfile = Profile::query()->where('slug', Profile::ADMIN_SLUG)->firstOrFail();
        $token = $auth->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/permission/{$permission->id}/profiles", ['profile_id' => $adminProfile->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.profile_id.0', 'No se pueden asignar permisos al perfil Admin.');

        $this->withToken($token)
            ->deleteJson("/api/permission/{$permission->id}/profiles/{$adminProfile->id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.profile.0', 'No se pueden quitar permisos del perfil Admin.');
    }

    public function test_soft_deleted_permission_returns_not_found(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        $permission = Permission::factory()->create();
        $permission->delete();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson("/api/permission/{$permission->id}")
            ->assertNotFound();
    }

    public function test_user_detach_is_idempotent(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_CUSTOMERS')->firstOrFail();
        $user = User::factory()->create();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->deleteJson("/api/permission/{$permission->id}/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.users', []);
    }
}
