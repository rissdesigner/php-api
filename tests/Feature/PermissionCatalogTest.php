<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PermissionGroup;
use App\Models\PermissionRoute;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_is_present_after_migrate(): void
    {
        $this->assertTrue(PermissionGroup::query()->where('slug', 'catalogs')->exists());
        $this->assertTrue(PermissionGroup::query()->where('slug', 'contacts.logs')->exists());
        $this->assertTrue(PermissionGroup::query()->where('slug', 'administration')->exists());
        $this->assertTrue(Permission::query()->where('slug', 'GET_CONTACTS')->exists());
        $this->assertTrue(Permission::query()->where('slug', 'GET_OPPORTUNITIES')->exists());
        $this->assertTrue(Permission::query()->where('slug', 'GET_QUOTES')->exists());
        $this->assertSame(
            3,
            PermissionRoute::query()
                ->where('method', 'GET')
                ->where('uri', 'sale/{sale}')
                ->whereHas('permission', fn ($query) => $query->whereIn('slug', [
                    'GET_OPPORTUNITIES',
                    'GET_QUOTES',
                    'GET_INVOICES',
                ]))
                ->count()
        );
        $this->assertTrue(Permission::query()->where('slug', 'QUOTE_APPLY_DISCOUNT')->exists());
        $this->assertTrue(Permission::query()->where('slug', 'QUOTE_EDIT_PRICE')->exists());
        $this->assertTrue(
            PermissionRoute::query()
                ->where('method', 'POST')
                ->where('uri', 'quote/{quote}/clone')
                ->whereHas('permission', fn ($query) => $query->where('slug', 'POST_QUOTE_ID_CLONE'))
                ->exists()
        );
        $this->assertTrue(Permission::query()->where('slug', 'GET_INVOICES')->exists());
        $this->assertTrue(Permission::query()->where('slug', 'GET_PROFILES')->exists());
        $this->assertTrue(
            PermissionRoute::query()
                ->where('method', 'POST')
                ->where('uri', 'profile/{profile}/users')
                ->whereHas('permission', fn ($query) => $query->where('slug', 'GET_PROFILES'))
                ->exists()
        );
        $this->assertTrue(
            PermissionRoute::query()
                ->where('method', 'DELETE')
                ->where('uri', 'profile/{profile}/users/{user}')
                ->whereHas('permission', fn ($query) => $query->where('slug', 'GET_PROFILES'))
                ->exists()
        );

        $routeCount = PermissionRoute::query()->count();
        $uniqueCount = PermissionRoute::query()
            ->select('permission_id', 'method', 'uri')
            ->distinct()
            ->count();
        $this->assertSame($routeCount, $uniqueCount);
        $this->assertGreaterThan(0, $routeCount);
        $this->assertTrue(Permission::query()->where('slug', 'GET_STATUSES')->exists());
        $this->assertGreaterThanOrEqual(
            2,
            PermissionRoute::query()
                ->where('method', 'GET')
                ->where('uri', 'statuses/{statusType}')
                ->count()
        );
        $this->assertTrue(Permission::query()->where('slug', 'MANAGE_PRODUCTS')->exists());
        $this->assertTrue(Permission::query()->where('slug', 'MANAGE_CURRENCIES')->exists());
        $this->assertFalse(Permission::query()->where('slug', 'GET_COUNTRIES')->exists());
        $this->assertTrue(
            PermissionRoute::query()
                ->where('method', 'GET')
                ->where('uri', 'catalogs/currencies')
                ->whereHas('permission', fn ($query) => $query->where('slug', 'GET_QUOTES'))
                ->exists()
        );
        $this->assertTrue(
            PermissionRoute::query()
                ->where('method', 'GET')
                ->where('uri', 'quote/{quote}/pdf')
                ->whereHas('permission', fn ($query) => $query->where('slug', 'GET_QUOTES'))
                ->exists()
        );
        $this->assertTrue(
            PermissionRoute::query()
                ->where('method', 'GET')
                ->where('uri', 'invoice/{invoice}/pdf')
                ->whereHas('permission', fn ($query) => $query->where('slug', 'GET_INVOICES'))
                ->exists()
        );
    }

    public function test_admin_profile_has_every_catalog_permission(): void
    {
        $profile = Profile::query()->where('slug', Profile::ADMIN_SLUG)->firstOrFail();

        $this->assertSame(
            Permission::query()->count(),
            $profile->permissions()->count()
        );
    }

    public function test_factory_assigns_admin_profile_to_admin_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);

        $this->assertTrue($admin->profiles()->where('slug', Profile::ADMIN_SLUG)->exists());
        $this->assertFalse($user->profiles()->where('slug', Profile::ADMIN_SLUG)->exists());
        $this->assertTrue($admin->hasPermission('GET_USERS'));
        $this->assertFalse($user->hasPermission('GET_USERS'));
    }

    public function test_without_admin_profile_state_detaches_the_profile(): void
    {
        $admin = User::factory()->withoutAdminProfile()->create(['role' => 'admin']);

        $this->assertFalse($admin->profiles()->where('slug', Profile::ADMIN_SLUG)->exists());
        $this->assertFalse($admin->hasPermission('GET_USERS'));
    }
}
