<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Permission;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfilesCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_routes_require_authentication(): void
    {
        $profile = Profile::factory()->create();

        $this->getJson('/api/profiles')->assertUnauthorized();
        $this->postJson('/api/profile', [])->assertUnauthorized();
        $this->getJson("/api/profile/{$profile->id}")->assertUnauthorized();
        $this->putJson("/api/profile/{$profile->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/profile/{$profile->id}")->assertUnauthorized();
        $this->postJson("/api/profile/{$profile->id}/users", [])->assertUnauthorized();
        $this->deleteJson("/api/profile/{$profile->id}/users/1")->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_manage_profiles(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $profile = Profile::factory()->create();

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/profiles')
            ->assertForbidden();

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson("/api/profile/{$profile->id}")
            ->assertForbidden();

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson("/api/profile/{$profile->id}/users", ['user_ids' => [$user->id]])
            ->assertForbidden();
    }

    public function test_it_lists_creates_updates_and_deletes_a_profile(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();
        $token = $admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/profiles')
            ->assertOk()
            ->assertJsonFragment(['slug' => Profile::ADMIN_SLUG]);

        $created = $this->withToken($token)->postJson('/api/profile', [
            'slug' => 'sales',
            'name' => 'Sales',
            'description' => 'Sales access',
            'permission_ids' => [$permission->id],
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.slug', 'sales')
            ->assertJsonPath('data.name', 'Sales')
            ->assertJsonPath('data.users_count', 0)
            ->assertJsonPath('data.users', [])
            ->assertJsonPath('data.permissions.0.id', $permission->id);

        $id = $created->json('data.id');

        $this->withToken($token)
            ->putJson("/api/profile/{$id}", [
                'name' => 'Sales team',
                'permission_ids' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Sales team')
            ->assertJsonPath('data.permissions', []);

        $this->withToken($token)
            ->deleteJson("/api/profile/{$id}")
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->assertSoftDeleted('profiles', ['id' => $id]);
    }

    public function test_it_rejects_deleting_the_admin_profile(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'language' => 'English']);
        $profile = Profile::query()->where('slug', Profile::ADMIN_SLUG)->firstOrFail();

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->deleteJson("/api/profile/{$profile->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['profile']);
    }

    public function test_admin_profile_slug_cannot_be_changed(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $profile = Profile::query()->where('slug', Profile::ADMIN_SLUG)->firstOrFail();

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->putJson("/api/profile/{$profile->id}", [
                'slug' => 'not-admin',
                'name' => 'Administrators',
            ])
            ->assertOk()
            ->assertJsonPath('data.slug', 'admin')
            ->assertJsonPath('data.name', 'Administrators');
    }

    public function test_show_includes_users_and_permissions(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'language' => Language::English,
            'name' => 'Admin User',
            'job_title' => 'CTO',
        ]);
        $profile = Profile::factory()->create();
        $assigned = User::factory()->create([
            'name' => 'Assigned User',
            'login' => 'assigned',
            'email' => 'assigned@example.com',
            'role' => 'user',
            'job_title' => 'Analyst',
        ]);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();
        $profile->users()->attach($assigned);
        $profile->permissions()->sync([$permission->id]);

        $user = $this->withToken($admin->createToken('api')->plainTextToken)
            ->getJson("/api/profile/{$profile->id}")
            ->assertOk()
            ->assertJsonPath('data.users_count', 1)
            ->assertJsonPath('data.permissions.0.id', $permission->id)
            ->assertJsonPath('data.permissions.0.slug', 'GET_CONTACTS')
            ->assertJsonPath('data.users.0.id', $assigned->id)
            ->assertJsonPath('data.users.0.name', 'Assigned User')
            ->assertJsonPath('data.users.0.login', 'assigned')
            ->assertJsonPath('data.users.0.email', 'assigned@example.com')
            ->assertJsonPath('data.users.0.role', 'user')
            ->assertJsonPath('data.users.0.job_title', 'Analyst')
            ->json('data.users.0');

        $this->assertArrayNotHasKey('permissions', $user);
        $this->assertArrayNotHasKey('last_login', $user);
    }

    public function test_it_attaches_and_detaches_users(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $profile = Profile::factory()->create();
        $first = User::factory()->create(['name' => 'Alpha']);
        $second = User::factory()->create(['name' => 'Beta']);
        $token = $admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/profile/{$profile->id}/users", [
                'user_ids' => [$first->id, $second->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.users_count', 2)
            ->assertJsonPath('data.users.0.id', $first->id)
            ->assertJsonPath('data.users.1.id', $second->id);

        $this->assertDatabaseHas('profile_user', [
            'profile_id' => $profile->id,
            'user_id' => $first->id,
        ]);
        $this->assertDatabaseHas('profile_user', [
            'profile_id' => $profile->id,
            'user_id' => $second->id,
        ]);

        $this->withToken($token)
            ->deleteJson("/api/profile/{$profile->id}/users/{$first->id}")
            ->assertOk()
            ->assertJsonPath('data.users_count', 1)
            ->assertJsonPath('data.users.0.id', $second->id);

        $this->assertDatabaseMissing('profile_user', [
            'profile_id' => $profile->id,
            'user_id' => $first->id,
        ]);
        $this->assertDatabaseHas('users', ['id' => $first->id]);
    }

    public function test_it_rejects_duplicate_user_assignment(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $profile = Profile::factory()->create();
        $user = User::factory()->create();
        $profile->users()->attach($user);

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->postJson("/api/profile/{$profile->id}/users", ['user_ids' => [$user->id]])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_ids.0', 'This user is already assigned to the profile.');
    }

    public function test_duplicate_user_assignment_message_is_spanish(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);
        $profile = Profile::factory()->create();
        $user = User::factory()->create();
        $profile->users()->attach($user);

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->postJson("/api/profile/{$profile->id}/users", ['user_ids' => [$user->id]])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_ids.0', 'Este usuario ya está asignado al perfil.');
    }

    public function test_detach_returns_not_found_when_user_is_not_assigned(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $profile = Profile::factory()->create();
        $user = User::factory()->create();

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->deleteJson("/api/profile/{$profile->id}/users/{$user->id}")
            ->assertNotFound();
    }
}
