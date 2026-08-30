<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_login_errors_are_in_english(): void
    {
        $this->postJson('/api/login', [
            'login' => 'missing@example.com',
            'password' => 'test',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid credentials.');
    }

    public function test_logout_message_is_spanish_for_spanish_user(): void
    {
        $user = User::factory()->create(['language' => Language::Spanish]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Sesión cerrada.');
    }

    public function test_logout_message_is_english_for_english_user(): void
    {
        $user = User::factory()->create(['language' => Language::English]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out.');
    }

    public function test_config_validation_is_spanish_for_spanish_user(): void
    {
        $user = User::factory()->create(['language' => Language::Spanish]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$user->id}/config", [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.config.0', 'Se requiere al menos un atributo de configuración.');
    }

    public function test_config_validation_is_english_for_english_user(): void
    {
        $user = User::factory()->create(['language' => Language::English]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$user->id}/config", [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.config.0', 'At least one configuration attribute is required.');
    }
}
