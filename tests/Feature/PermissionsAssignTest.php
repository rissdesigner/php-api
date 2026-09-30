<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Permission;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionsAssignTest extends TestCase
{
    use RefreshDatabase;

    public function test_assign_requires_authentication(): void
    {
        $this->postJson('/api/permissions/assign', [])->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_assign(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson('/api/permissions/assign', [
                'permission_ids' => [$permission->id],
                'user_ids' => [$user->id],
                'profile_ids' => [],
                'mode' => 'attach',
            ])
            ->assertForbidden();
    }

    public function test_user_with_catalog_slug_can_assign(): void
    {
        $auth = User::factory()->create(['role' => 'user', 'language' => Language::English]);
        $this->grantPermission($auth, 'GET_PERMISSION_GROUPS');
        $target = User::factory()->create();
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson('/api/permissions/assign', [
                'permission_ids' => [$permission->id],
                'user_ids' => [$target->id],
                'profile_ids' => [],
                'mode' => 'attach',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Permissions assigned.');
    }

    public function test_attach_adds_without_removing_existing_direct_permissions(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $existing = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();
        $added = Permission::query()->where('slug', 'GET_CUSTOMERS')->firstOrFail();
        $user = User::factory()->create();
        $profile = Profile::factory()->create();

        $user->permissions()->sync([$existing->id]);
        $profile->permissions()->sync([$existing->id]);

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson('/api/permissions/assign', [
                'permission_ids' => [$added->id],
                'user_ids' => [$user->id],
                'profile_ids' => [$profile->id],
                'mode' => 'attach',
            ])
            ->assertOk();

        $this->assertEqualsCanonicalizing(
            [$existing->id, $added->id],
            $user->fresh()->permissions->pluck('id')->all()
        );
        $this->assertEqualsCanonicalizing(
            [$existing->id, $added->id],
            $profile->fresh()->permissions->pluck('id')->all()
        );
    }

    public function test_replace_replaces_all_direct_permissions(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $existing = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();
        $replacement = Permission::query()->where('slug', 'GET_CUSTOMERS')->firstOrFail();
        $user = User::factory()->create();
        $profile = Profile::factory()->create();

        $user->permissions()->sync([$existing->id]);
        $profile->permissions()->sync([$existing->id]);

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson('/api/permissions/assign', [
                'permission_ids' => [$replacement->id],
                'user_ids' => [$user->id],
                'profile_ids' => [$profile->id],
                'mode' => 'replace',
            ])
            ->assertOk();

        $this->assertSame([$replacement->id], $user->fresh()->permissions->pluck('id')->all());
        $this->assertSame([$replacement->id], $profile->fresh()->permissions->pluck('id')->all());
    }

    public function test_attach_is_idempotent(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();
        $user = User::factory()->create();
        $payload = [
            'permission_ids' => [$permission->id],
            'user_ids' => [$user->id],
            'profile_ids' => [],
            'mode' => 'attach',
        ];
        $token = $auth->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/permissions/assign', $payload)->assertOk();
        $this->withToken($token)->postJson('/api/permissions/assign', $payload)->assertOk();

        $this->assertSame(1, $user->fresh()->permissions()->count());
    }

    public function test_it_rejects_admin_profiles(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();
        $adminProfile = Profile::query()->where('slug', Profile::ADMIN_SLUG)->firstOrFail();
        $other = Profile::factory()->create();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson('/api/permissions/assign', [
                'permission_ids' => [$permission->id],
                'user_ids' => [],
                'profile_ids' => [$other->id, $adminProfile->id],
                'mode' => 'attach',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.profile_ids.0', 'Permissions cannot be assigned to the Admin profile.');

        $this->assertFalse($other->fresh()->permissions->contains($permission));
    }

    public function test_admin_profile_message_is_spanish(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();
        $adminProfile = Profile::query()->where('slug', Profile::ADMIN_SLUG)->firstOrFail();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson('/api/permissions/assign', [
                'permission_ids' => [$permission->id],
                'user_ids' => [],
                'profile_ids' => [$adminProfile->id],
                'mode' => 'replace',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.profile_ids.0', 'No se pueden asignar permisos al perfil Admin.');
    }

    public function test_it_requires_at_least_one_user_or_profile(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson('/api/permissions/assign', [
                'permission_ids' => [$permission->id],
                'user_ids' => [],
                'profile_ids' => [],
                'mode' => 'attach',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_ids.0', 'At least one user or profile is required.');
    }

    public function test_it_requires_permission_ids_and_present_target_arrays(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $token = $auth->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/permissions/assign', [
                'permission_ids' => [],
                'user_ids' => [1],
                'profile_ids' => [],
                'mode' => 'attach',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permission_ids']);

        $this->withToken($token)
            ->postJson('/api/permissions/assign', [
                'permission_ids' => [Permission::query()->where('slug', 'GET_CONTACTS')->value('id')],
                'mode' => 'attach',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_ids', 'profile_ids']);
    }

    public function test_replace_does_not_remove_profile_permissions_from_the_user(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $target = User::factory()->create(['role' => 'admin']);
        $extra = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->postJson('/api/permissions/assign', [
                'permission_ids' => [$extra->id],
                'user_ids' => [$target->id],
                'profile_ids' => [],
                'mode' => 'replace',
            ])
            ->assertOk();

        $this->assertTrue($target->fresh()->hasPermission('GET_USERS'));
        $this->assertSame([$extra->id], $target->fresh()->permissions->pluck('id')->all());
    }
}
