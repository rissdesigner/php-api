<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_requires_authentication(): void
    {
        $user = User::factory()->create();

        $this->postJson("/api/user/{$user->id}/config", [
            'light_mode' => false,
        ])->assertUnauthorized();
    }

    public function test_user_can_update_own_light_mode(): void
    {
        $user = User::factory()->create([
            'light_mode' => true,
            'language' => Language::English,
            'role' => 'admin',
        ]);

        $response = $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$user->id}/config", [
                'light_mode' => false,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.light_mode', false)
            ->assertJsonPath('data.language', 'English');

        $this->assertFalse($user->fresh()->light_mode);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson("/api/user/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.light_mode', false);
    }

    public function test_partial_update_does_not_change_omitted_attributes(): void
    {
        $user = User::factory()->create([
            'light_mode' => true,
            'language' => Language::English,
            'role' => 'admin',
        ]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$user->id}/config", [
                'language' => 'Spanish',
            ])
            ->assertOk()
            ->assertJsonPath('data.language', 'Spanish')
            ->assertJsonPath('data.light_mode', true);

        $user->refresh();

        $this->assertTrue($user->light_mode);
        $this->assertSame(Language::Spanish, $user->language);
    }

    public function test_admin_can_update_another_user_config(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create([
            'light_mode' => true,
            'language' => Language::English,
        ]);

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$target->id}/config", [
                'light_mode' => false,
                'language' => 'Spanish',
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $target->id)
            ->assertJsonPath('data.light_mode', false)
            ->assertJsonPath('data.language', 'Spanish');

        $target->refresh();

        $this->assertFalse($target->light_mode);
        $this->assertSame(Language::Spanish, $target->language);
    }

    public function test_non_admin_cannot_update_another_user_config(): void
    {
        $user = User::factory()->create(['role' => 'user', 'light_mode' => true]);
        $other = User::factory()->create(['light_mode' => true]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$other->id}/config", [
                'light_mode' => false,
            ])
            ->assertForbidden();

        $this->assertTrue($other->fresh()->light_mode);
    }

    public function test_config_returns_not_found_for_missing_user(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson('/api/user/999/config', [
                'light_mode' => false,
            ])
            ->assertNotFound();
    }

    public function test_empty_body_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$user->id}/config", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['config']);
    }

    public function test_unknown_attribute_is_rejected(): void
    {
        $user = User::factory()->create(['light_mode' => true]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$user->id}/config", [
                'timezone' => 'UTC',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['timezone']);

        $this->assertTrue($user->fresh()->light_mode);
    }

    public function test_light_mode_must_be_boolean(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$user->id}/config", [
                'light_mode' => 'dark',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['light_mode']);
    }

    public function test_language_must_be_a_valid_enum(): void
    {
        $user = User::factory()->create(['language' => Language::English]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->postJson("/api/user/{$user->id}/config", [
                'language' => 'French',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['language']);

        $this->assertSame(Language::English, $user->fresh()->language);
    }
}
