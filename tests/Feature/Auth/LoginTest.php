<?php

namespace Tests\Feature\Auth;

use App\Enums\Language;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_requires_login_and_password(): void
    {
        $this->postJson('/api/login', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['login', 'password']);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create(['login' => 'jane']);

        $this->postJson('/api/login', [
            'login' => 'jane',
            'password' => 'wrong',
        ])->assertUnauthorized();
    }

    public function test_login_ignores_the_case_of_the_login(): void
    {
        $user = User::factory()->create(['login' => 'jane', 'password' => 'test']);

        $this->postJson('/api/login', ['login' => 'JANE', 'password' => 'test'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_login_returns_token_and_user(): void
    {
        $user = User::factory()->create([
            'login' => 'jane',
            'password' => 'test',
        ]);

        $response = $this->postJson('/api/login', [
            'login' => 'jane',
            'password' => 'test',
        ]);

        $response->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 3600)
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.login', 'jane')
            ->assertJsonPath('user.name', $user->name)
            ->assertJsonPath('user.role', $user->role)
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('user.light_mode', false)
            ->assertJsonPath('user.notes', null)
            ->assertJsonPath('user.language', 'Spanish')
            ->assertJsonPath('user.job_title', $user->job_title)
            ->assertJsonPath('user.image_profile', null)
            ->assertJsonMissingPath('user.password')
            ->assertJsonStructure([
                'token',
                'token_type',
                'expires_in',
                'user' => ['id', 'name', 'login', 'role', 'job_title', 'email', 'last_login', 'light_mode', 'notes', 'language', 'image_profile', 'permissions', 'company'],
            ]);

        $this->assertNull($response->json('user.company'));

        $this->assertNotEmpty($response->json('token'));
        $this->assertNotNull($response->json('user.last_login'));
        $this->assertNotNull($user->fresh()->last_login);
    }

    public function test_login_includes_the_related_company(): void
    {
        $company = Company::factory()->create([
            'slug' => 'acme',
            'name' => 'Acme',
            'legal_name' => 'Acme S.A. de C.V.',
            'tax_id' => 'ACM010101AB1',
            'phone' => '5512345678',
            'email' => 'hello@acme.test',
            'contact_name' => 'Ada Lovelace',
            'image' => 'company-images/acme.png',
        ]);
        User::factory()->create([
            'login' => 'jane',
            'password' => 'test',
            'company_id' => $company->id,
        ]);

        $this->postJson('/api/login', [
            'login' => 'jane',
            'password' => 'test',
        ])
            ->assertOk()
            ->assertJsonPath('user.company', [
                'slug' => 'acme',
                'name' => 'Acme',
                'legal_name' => 'Acme S.A. de C.V.',
                'tax_id' => 'ACM010101AB1',
                'phone' => '5512345678',
                'email' => 'hello@acme.test',
                'contact_name' => 'Ada Lovelace',
                'image' => 'company-images/acme.png',
            ]);
    }

    public function test_login_with_verified_email_returns_token_and_user(): void
    {
        $user = User::factory()->create([
            'login' => 'jane',
            'email' => 'jane@example.com',
            'password' => 'test',
        ]);

        $this->postJson('/api/login', [
            'login' => 'Jane@Example.com',
            'password' => 'test',
        ])
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.login', 'jane')
            ->assertJsonPath('user.email', 'jane@example.com');
    }

    public function test_login_with_unverified_email_is_forbidden(): void
    {
        User::factory()->unverified()->create([
            'email' => 'jane@example.com',
            'password' => 'test',
        ]);

        $this->postJson('/api/login', [
            'login' => 'jane@example.com',
            'password' => 'test',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Email is not verified.');
    }

    public function test_login_with_unknown_email_returns_invalid_credentials(): void
    {
        $this->postJson('/api/login', [
            'login' => 'missing@example.com',
            'password' => 'test',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid credentials.');
    }

    public function test_login_with_remember_me_expires_in_twelve_hours(): void
    {
        User::factory()->create([
            'login' => 'jane',
            'password' => 'test',
        ]);

        $this->postJson('/api/login', [
            'login' => 'jane',
            'password' => 'test',
            'remember_me' => true,
        ])
            ->assertOk()
            ->assertJsonPath('expires_in', 43200);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_me_returns_user_preferences(): void
    {
        $user = User::factory()->create([
            'login' => 'jane',
            'light_mode' => true,
            'notes' => 'Prefers compact layout.',
            'language' => 'English',
            'job_title' => 'Account Manager',
            'image_profile' => 'profile-images/jane.jpg',
        ]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.light_mode', true)
            ->assertJsonPath('user.notes', 'Prefers compact layout.')
            ->assertJsonPath('user.language', 'English')
            ->assertJsonPath('user.job_title', 'Account Manager')
            ->assertJsonPath('user.image_profile', 'profile-images/jane.jpg');
    }

    public function test_idle_api_token_is_rejected(): void
    {
        $user = User::factory()->create([
            'login' => 'jane',
            'password' => 'test',
        ]);

        $token = $this->postJson('/api/login', [
            'login' => 'jane',
            'password' => 'test',
        ])->json('token');

        $user->tokens()->first()->forceFill([
            'last_used_at' => now()->subHours(2),
            'created_at' => now()->subHours(2),
        ])->save();

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertUnauthorized();
    }

    public function test_remember_token_survives_two_hours_idle(): void
    {
        $user = User::factory()->create([
            'login' => 'jane',
            'password' => 'test',
        ]);

        $token = $this->postJson('/api/login', [
            'login' => 'jane',
            'password' => 'test',
            'remember_me' => true,
        ])->json('token');

        $user->tokens()->first()->forceFill([
            'last_used_at' => now()->subHours(2),
            'created_at' => now()->subHours(2),
        ])->save();

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.login', 'jane');
    }

    public function test_logout_routes_require_authentication(): void
    {
        $this->postJson('/api/logout')->assertUnauthorized();
        $this->postJson('/api/logout-all')->assertUnauthorized();
    }

    public function test_logout_deletes_only_the_current_token(): void
    {
        $user = User::factory()->create(['language' => Language::English]);
        $current = $user->createToken('api')->plainTextToken;
        $other = $user->createToken('api')->plainTextToken;

        $this->withToken($current)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out.');

        $this->withToken($current)->getJson('/api/me')->assertUnauthorized();
        $this->withToken($other)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_logout_all_deletes_every_token_for_the_user(): void
    {
        $user = User::factory()->create(['language' => Language::English]);
        $first = $user->createToken('api')->plainTextToken;
        $second = $user->createToken('remember')->plainTextToken;

        $this->withToken($first)
            ->postJson('/api/logout-all')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out from all devices.');

        $this->withToken($first)->getJson('/api/me')->assertUnauthorized();
        $this->withToken($second)->getJson('/api/me')->assertUnauthorized();
        $this->assertSame(0, $user->tokens()->count());
    }
}
