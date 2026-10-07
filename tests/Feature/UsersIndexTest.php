<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Address;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsersIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_default_to_id_descending_and_twenty_per_page(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        User::factory()->count(20)->create();

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/users');

        $ids = collect($response->json('data'))->pluck('id')->all();

        $response->assertOk()
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonCount(20, 'data');

        $sorted = $ids;
        rsort($sorted);
        $this->assertSame($sorted, $ids);
        $this->assertSame(User::query()->max('id'), $ids[0]);
    }

    public function test_users_can_be_sorted_by_login_ascending_and_descending(): void
    {
        $auth = User::factory()->create(['login' => 'zzz_auth']);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->create(['login' => 'bravo']);
        User::factory()->create(['login' => 'alpha']);
        $token = $auth->createToken('api')->plainTextToken;

        $asc = $this->withToken($token)->getJson('/api/users?sort=login');
        $desc = $this->withToken($token)->getJson('/api/users?sort=-login');

        $asc->assertOk();
        $desc->assertOk();

        $this->assertSame(['alpha', 'bravo', 'zzz_auth'], collect($asc->json('data'))->pluck('login')->all());
        $this->assertSame(['zzz_auth', 'bravo', 'alpha'], collect($desc->json('data'))->pluck('login')->all());
    }

    public function test_users_reject_disallowed_sort_columns(): void
    {
        $user = User::factory()->create();
        $this->grantPermission($user, 'GET_USERS');
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/users?sort=password')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/users?sort=unknown')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/users?filter[password]=secret')->assertUnprocessable();
    }

    public function test_users_filter_login_is_exact_and_supports_csv(): void
    {
        $auth = User::factory()->create(['login' => 'authuser']);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->create(['login' => 'admin']);
        User::factory()->create(['login' => 'user1']);
        User::factory()->create(['login' => 'bsmith']);
        $token = $auth->createToken('api')->plainTextToken;

        $exact = $this->withToken($token)->getJson('/api/users?filter[login]=admin');
        $csv = $this->withToken($token)->getJson('/api/users?filter[login]=admin,user1');
        $partial = $this->withToken($token)->getJson('/api/users?filter[login]=smi');

        $exact->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.login', 'admin');
        $csv->assertOk();
        $this->assertSame(['admin', 'user1'], collect($csv->json('data'))->pluck('login')->sort()->values()->all());
        $partial->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_users_filter_role_is_exact_and_supports_csv(): void
    {
        $auth = User::factory()->create(['login' => 'authuser', 'role' => 'user']);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->create(['login' => 'admin', 'role' => 'admin']);
        User::factory()->create(['login' => 'regular', 'role' => 'user']);
        $token = $auth->createToken('api')->plainTextToken;

        $adminOnly = $this->withToken($token)->getJson('/api/users?filter[role]=admin');
        $both = $this->withToken($token)->getJson('/api/users?filter[role]=user,admin');

        $adminOnly->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.login', 'admin');
        $both->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_users_filter_email_is_partial(): void
    {
        $auth = User::factory()->create(['login' => 'authuser', 'email' => 'auth@example.com']);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->create(['login' => 'tester', 'email' => 'tester@example.com']);
        User::factory()->create(['login' => 'other', 'email' => 'other@sample.org']);

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/users?filter[email]=test');

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.login', 'tester');
    }

    public function test_users_filter_name_is_partial(): void
    {
        $auth = User::factory()->create(['name' => 'Auth User', 'login' => 'authuser']);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->create(['name' => 'Ana Lopez', 'login' => 'alopez']);
        User::factory()->create(['name' => 'Bob Smith', 'login' => 'bsmith']);

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/users?filter[name]=Ana')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Ana Lopez');
    }

    public function test_users_filter_email_verified_at_matches_full_day(): void
    {
        $auth = User::factory()->create([
            'login' => 'authuser',
            'email_verified_at' => '2026-01-01 12:00:00',
        ]);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->create(['login' => 'on_day', 'email_verified_at' => '2026-08-28 15:30:00']);
        User::factory()->create(['login' => 'before', 'email_verified_at' => '2026-08-27 23:59:59']);
        User::factory()->create(['login' => 'after', 'email_verified_at' => '2026-08-29 00:00:00']);

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/users?filter[email_verified_at]=2026-08-28');

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.login', 'on_day');
    }

    public function test_users_filter_last_login_supports_inclusive_range(): void
    {
        $auth = User::factory()->create([
            'login' => 'authuser',
            'last_login' => '2026-01-01 12:00:00',
        ]);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->create(['login' => 'start', 'last_login' => '2026-08-01 00:00:00']);
        User::factory()->create(['login' => 'end', 'last_login' => '2026-08-31 23:00:00']);
        User::factory()->create(['login' => 'before', 'last_login' => '2026-07-31 23:59:59']);
        User::factory()->create(['login' => 'after', 'last_login' => '2026-09-01 00:00:00']);

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/users?filter[last_login]=2026-08-01,2026-08-31');

        $response->assertOk();
        $this->assertSame(
            ['end', 'start'],
            collect($response->json('data'))->pluck('login')->sort()->values()->all()
        );
    }

    public function test_users_ignore_empty_login_filter(): void
    {
        $auth = User::factory()->create(['login' => 'authuser']);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->count(2)->create();

        $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/users?filter[login]=')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_users_filter_language_and_light_mode_are_exact(): void
    {
        $auth = User::factory()->create([
            'language' => Language::Spanish,
            'light_mode' => false,
        ]);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->create(['language' => Language::English, 'light_mode' => false, 'login' => 'english']);
        User::factory()->create(['language' => Language::Spanish, 'light_mode' => true, 'login' => 'light']);
        $token = $auth->createToken('api')->plainTextToken;

        $byLanguage = $this->withToken($token)->getJson('/api/users?filter[language]=English');
        $byLight = $this->withToken($token)->getJson('/api/users?filter[light_mode]=1');

        $byLanguage->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.login', 'english');
        $byLight->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.login', 'light');
    }

    public function test_users_combine_filter_sort_and_pagination(): void
    {
        $auth = User::factory()->create(['login' => 'authlogin', 'role' => 'user', 'email' => 'auth@example.com']);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->create(['login' => 'zeta', 'role' => 'user', 'email' => 'zeta@test.com']);
        User::factory()->create(['login' => 'alpha', 'role' => 'user', 'email' => 'alpha@test.com']);
        User::factory()->create(['login' => 'mu', 'role' => 'user', 'email' => 'mu@test.com']);
        User::factory()->create(['login' => 'bob', 'role' => 'admin', 'email' => 'bob@test.com']);

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/users?filter[login]=alpha,mu,zeta&filter[role]=user&filter[email]=test&sort=login&per_page=2&page=2');

        $response->assertOk()
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.login', 'zeta');
    }

    public function test_users_can_filter_and_sort_by_address_name(): void
    {
        $auth = User::factory()->create(['login' => 'auth']);
        $this->grantPermission($auth, 'GET_USERS');

        $texas = State::factory()->create(['name' => 'Texas']);
        $texas->country->update(['name' => 'United States']);
        $austin = Address::factory()->create([
            'country_id' => $texas->country_id,
            'state_id' => $texas->id,
            'city' => 'Austin',
            'line_1' => '1 Main',
        ]);

        $berlinState = State::factory()->create(['name' => 'Berlin']);
        $berlinState->country->update(['name' => 'Germany']);
        $berlin = Address::factory()->create([
            'country_id' => $berlinState->country_id,
            'state_id' => $berlinState->id,
            'city' => 'Berlin',
            'line_1' => '2 Main',
        ]);

        User::factory()->create(['address_id' => $austin->id, 'login' => 'us_user']);
        User::factory()->create(['address_id' => $berlin->id, 'login' => 'de_user']);
        $token = $auth->createToken('api')->plainTextToken;

        $sorted = $this->withToken($token)->getJson('/api/users?sort=address_name');
        $filtered = $this->withToken($token)->getJson('/api/users?filter[address_name]=Austin');

        $sorted->assertOk();
        $this->assertSame(
            ['Germany, Berlin, Berlin, 2 Main', 'United States, Texas, Austin, 1 Main'],
            collect($sorted->json('data'))->pluck('address_name')->filter()->values()->all()
        );

        $filtered->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.login', 'us_user');
    }

    public function test_users_logins_requires_authentication(): void
    {
        $this->getJson('/api/users/logins')->assertUnauthorized();
    }

    public function test_users_logins_returns_active_logins_sorted(): void
    {
        $auth = User::factory()->create(['login' => 'user1']);
        $this->grantPermission($auth, 'GET_USERS');
        User::factory()->create(['login' => 'admin']);
        User::factory()->create(['login' => 'zeta'])->delete();

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/users/logins');

        $response->assertOk()
            ->assertExactJson([
                'data' => ['admin', 'user1'],
            ]);
    }
}
