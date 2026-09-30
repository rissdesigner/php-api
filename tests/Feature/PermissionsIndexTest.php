<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Permission;
use App\Models\PermissionGroup;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionsIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_permissions_require_authentication(): void
    {
        $this->getJson('/api/permissions')->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_list_permissions(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/permissions')
            ->assertForbidden();
    }

    public function test_user_with_catalog_slug_can_list_permissions(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->grantPermission($user, 'GET_PERMISSION_GROUPS');

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/permissions')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.current_page', 1);
    }

    public function test_permissions_default_to_id_ascending_and_twenty_per_page(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $total = Permission::query()->count();

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/permissions');

        $ids = collect($response->json('data'))->pluck('id')->all();

        $response->assertOk()
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.total', $total)
            ->assertJsonCount(min(20, $total), 'data');

        $sorted = $ids;
        sort($sorted);
        $this->assertSame($sorted, $ids);
    }

    public function test_list_item_shape_does_not_expose_localized_columns(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);

        $row = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/permissions?filter[name]=View contacts')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'GET_CONTACTS')
            ->assertJsonPath('data.0.name', 'View contacts')
            ->assertJsonPath('data.0.group', 'Contacts')
            ->assertJsonPath('data.0.description', 'View the contacts list.')
            ->json('data.0');

        $this->assertArrayHasKey('id', $row);
        $this->assertArrayHasKey('sort_order', $row);
        $this->assertArrayHasKey('created_at', $row);
        $this->assertArrayHasKey('users_count', $row);
        $this->assertArrayNotHasKey('name_es', $row);
        $this->assertArrayNotHasKey('description_es', $row);
        $this->assertArrayNotHasKey('updated_at', $row);
        $this->assertArrayNotHasKey('routes', $row);
    }

    public function test_spanish_user_receives_spanish_name_group_and_description(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/permissions?filter[name]=Ver contactos')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'GET_CONTACTS')
            ->assertJsonPath('data.0.name', 'Ver contactos')
            ->assertJsonPath('data.0.group', 'Contactos')
            ->assertJsonPath('data.0.description', 'Ver el listado de contactos.');
    }

    public function test_english_filter_does_not_match_spanish_name(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/permissions?filter[name]=Ver contactos')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_permissions_can_be_sorted_by_localized_name(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->makeSortablePermissions();
        $token = $auth->createToken('api')->plainTextToken;

        $asc = $this->withToken($token)->getJson('/api/permissions?sort=name&filter[sort_order]=9999');
        $desc = $this->withToken($token)->getJson('/api/permissions?sort=-name&filter[sort_order]=9999');

        $this->assertSame(['Alpha', 'Beta'], collect($asc->json('data'))->pluck('name')->all());
        $this->assertSame(['Beta', 'Alpha'], collect($desc->json('data'))->pluck('name')->all());
    }

    public function test_permissions_can_be_sorted_by_spanish_name(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);
        $this->makeSortablePermissions();

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/permissions?sort=name&filter[sort_order]=9999');

        $this->assertSame(['Ardilla', 'Zorro'], collect($response->json('data'))->pluck('name')->all());
    }

    public function test_permissions_can_be_sorted_and_filtered_by_localized_group(): void
    {
        $this->makeSortableGroups();
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $token = $auth->createToken('api')->plainTextToken;

        $asc = $this->withToken($token)->getJson('/api/permissions?sort=group&filter[sort_order]=8888');
        $this->assertSame(['Alpha Group', 'Zebra Group'], collect($asc->json('data'))->pluck('group')->all());

        $this->withToken($token)
            ->getJson('/api/permissions?filter[group]=Zebra')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.group', 'Zebra Group');
    }

    public function test_permissions_can_be_sorted_and_filtered_by_spanish_group(): void
    {
        $this->makeSortableGroups();
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);
        $token = $auth->createToken('api')->plainTextToken;

        $asc = $this->withToken($token)->getJson('/api/permissions?sort=group&filter[sort_order]=8888');
        $this->assertSame(['Grupo Alfa', 'Grupo Zeta'], collect($asc->json('data'))->pluck('group')->all());

        $this->withToken($token)
            ->getJson('/api/permissions?filter[group]=Zeta')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.group', 'Grupo Zeta');
    }

    public function test_soft_deleted_permissions_are_excluded(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::factory()->create(['sort_order' => 7777]);
        $permission->delete();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/permissions?filter[sort_order]=7777')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_users_count_is_direct_assignments_only(): void
    {
        $auth = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $permission = Permission::query()->where('slug', 'GET_CONTACTS')->firstOrFail();
        $direct = User::factory()->create();
        $viaProfile = User::factory()->create();
        $profile = Profile::factory()->create();

        $permission->users()->attach($direct);
        $profile->permissions()->sync([$permission->id]);
        $viaProfile->profiles()->sync([$profile->id]);

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/permissions?filter[name]=View contacts')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'GET_CONTACTS')
            ->assertJsonPath('data.0.users_count', 1);

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/permissions?filter[users_count]=1')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'GET_CONTACTS');
    }

    public function test_permissions_reject_disallowed_sort_columns(): void
    {
        $user = User::factory()->create();
        $this->grantPermission($user, 'GET_PERMISSION_GROUPS');
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/permissions?sort=slug')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/permissions?filter[slug]=GET_CONTACTS')->assertUnprocessable();
    }

    /**
     * @return list<Permission>
     */
    private function makeSortablePermissions(): array
    {
        $group = PermissionGroup::query()->firstOrFail();

        return [
            Permission::factory()->create([
                'permission_group_id' => $group->id,
                'name' => 'Alpha',
                'name_es' => 'Zorro',
                'sort_order' => 9999,
            ]),
            Permission::factory()->create([
                'permission_group_id' => $group->id,
                'name' => 'Beta',
                'name_es' => 'Ardilla',
                'sort_order' => 9999,
            ]),
        ];
    }

    private function makeSortableGroups(): void
    {
        $zebra = PermissionGroup::query()->create([
            'slug' => 'sort-zebra',
            'name' => 'Zebra Group',
            'name_es' => 'Grupo Alfa',
            'sort_order' => 90,
        ]);
        $alpha = PermissionGroup::query()->create([
            'slug' => 'sort-alpha',
            'name' => 'Alpha Group',
            'name_es' => 'Grupo Zeta',
            'sort_order' => 91,
        ]);

        Permission::factory()->create([
            'permission_group_id' => $zebra->id,
            'sort_order' => 8888,
        ]);
        Permission::factory()->create([
            'permission_group_id' => $alpha->id,
            'sort_order' => 8888,
        ]);
    }
}
