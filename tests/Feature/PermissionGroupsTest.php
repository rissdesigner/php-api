<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Permission;
use App\Models\PermissionGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionGroupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_groups_require_authentication(): void
    {
        $this->getJson('/api/permission-groups')->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_list_groups(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/permission-groups')
            ->assertForbidden();
    }

    public function test_it_returns_the_localized_permission_tree(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'language' => Language::English]);

        $response = $this->withToken($admin->createToken('api')->plainTextToken)
            ->getJson('/api/permission-groups')
            ->assertOk();

        $slugs = collect($response->json('data'))->pluck('slug')->all();
        $this->assertSame([
            'catalogs',
            'contacts',
            'opportunities',
            'quotes',
            'invoices',
            'payments',
            'events',
            'users',
            'administration',
            'sales_goals',
            'dashboard',
            'assistant',
            'emails',
            'reports',
        ], $slugs);

        $contacts = collect($response->json('data'))->firstWhere('slug', 'contacts');
        $this->assertSame('Contacts', $contacts['name']);
        $this->assertSame('contacts.logs', $contacts['children'][0]['slug']);
        $this->assertNotEmpty($contacts['permissions']);

        $permission = $contacts['permissions'][0];
        $this->assertSame(['id', 'slug', 'name', 'description', 'sort_order'], array_keys($permission));
        $this->assertSame('GET_CONTACTS', $permission['slug']);
        $this->assertSame('View contacts', $permission['name']);
        $this->assertSame('View the contacts list.', $permission['description']);
        $this->assertArrayNotHasKey('name_es', $contacts);
        $this->assertArrayNotHasKey('name_es', $permission);
        $this->assertArrayNotHasKey('description_es', $permission);
        $this->assertArrayNotHasKey('routes', $permission);

        $permissionSlugs = collect($contacts['permissions'])->pluck('slug')->all();
        $this->assertSame($permissionSlugs, collect($contacts['permissions'])->sortBy('sort_order')->pluck('slug')->values()->all());
    }

    public function test_spanish_user_receives_spanish_tree_names(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);

        $response = $this->withToken($admin->createToken('api')->plainTextToken)
            ->getJson('/api/permission-groups')
            ->assertOk();

        $contacts = collect($response->json('data'))->firstWhere('slug', 'contacts');
        $this->assertSame('Contactos', $contacts['name']);
        $this->assertSame('Ver contactos', $contacts['permissions'][0]['name']);
        $this->assertSame('Ver el listado de contactos.', $contacts['permissions'][0]['description']);
        $this->assertSame('Bitácora', $contacts['children'][0]['name']);
    }

    public function test_soft_deleted_permissions_are_excluded_from_the_tree(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $group = PermissionGroup::query()->where('slug', 'contacts')->firstOrFail();
        $permission = Permission::factory()->create([
            'permission_group_id' => $group->id,
            'slug' => 'GONE_CONTACT',
            'sort_order' => 99,
        ]);
        $permission->delete();

        $response = $this->withToken($admin->createToken('api')->plainTextToken)
            ->getJson('/api/permission-groups')
            ->assertOk();

        $contacts = collect($response->json('data'))->firstWhere('slug', 'contacts');
        $this->assertFalse(collect($contacts['permissions'])->contains('slug', 'GONE_CONTACT'));
    }

    public function test_it_syncs_extra_user_permissions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$user->id}/permissions", [
                'permission_ids' => [$permission->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.permissions.0.id', $permission->id);

        $this->assertTrue($user->fresh()->permissions->contains($permission));

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$user->id}/permissions", [
                'permission_ids' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.permissions', []);

        $this->assertDatabaseMissing('permission_user', ['user_id' => $user->id]);
    }

    public function test_sync_permissions_does_not_detach_profile_permissions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create(['role' => 'admin']);
        $extra = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();

        $target->permissions()->sync([$extra->id]);

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$target->id}/permissions", [
                'permission_ids' => [],
            ])
            ->assertOk();

        $this->assertTrue($target->fresh()->profiles()->where('slug', 'admin')->exists());
        $this->assertTrue($target->fresh()->hasPermission('GET_USERS'));
        $this->assertDatabaseMissing('permission_user', ['user_id' => $target->id]);
    }
}
