<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_update_requires_authentication(): void
    {
        $user = User::factory()->create();

        $this->putJson("/api/user/{$user->id}/password", $this->passwordPayload())
            ->assertUnauthorized();
    }

    public function test_non_admin_cannot_update_another_user_password(): void
    {
        $actor = User::factory()->create(['role' => 'user']);
        $user = User::factory()->create();

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}/password", $this->passwordPayload())
            ->assertForbidden();

        $this->assertTrue(Hash::check('test', $user->fresh()->password));
    }

    public function test_user_can_update_own_password(): void
    {
        $user = User::factory()->create();

        $this->actingAsApi($user)
            ->putJson("/api/user/{$user->id}/password", $this->passwordPayload())
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonMissingPath('data.password');

        $this->assertTrue(Hash::check('Kx9mP2vLqW8n', $user->fresh()->password));
        $this->assertFalse(Hash::check('test', $user->fresh()->password));
        $this->assertSame($user->id, $user->fresh()->updated_by);
    }

    public function test_admin_can_update_another_user_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();

        $this->actingAsApi($admin)
            ->putJson("/api/user/{$user->id}/password", $this->passwordPayload())
            ->assertOk();

        $this->assertTrue(Hash::check('Kx9mP2vLqW8n', $user->fresh()->password));
        $this->assertSame($admin->id, $user->fresh()->updated_by);
    }

    public function test_it_rejects_incorrect_old_password(): void
    {
        $user = User::factory()->create(['language' => Language::English]);

        $this->actingAsApi($user)
            ->putJson("/api/user/{$user->id}/password", $this->passwordPayload(old: 'wrong-pass'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['old_password'])
            ->assertJsonPath('errors.old_password.0', 'The current password is incorrect.');

        $this->assertTrue(Hash::check('test', $user->fresh()->password));
    }

    public function test_it_rejects_mismatched_confirmation(): void
    {
        $user = User::factory()->create();

        $this->actingAsApi($user)
            ->putJson("/api/user/{$user->id}/password", [
                'old_password' => 'test',
                'new_password' => 'Kx9mP2vLqW8n',
                'confirm_password' => 'Kx9mP2vLqW8x',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_password']);
    }

    public function test_it_rejects_passwords_missing_required_complexity(): void
    {
        $user = User::factory()->create();

        foreach (['short1A', 'noupper12', 'NOLOWER12', 'NoNumberAB'] as $password) {
            $this->actingAsApi($user)
                ->putJson("/api/user/{$user->id}/password", $this->passwordPayload(new: $password))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['new_password']);
        }

        $this->assertTrue(Hash::check('test', $user->fresh()->password));
    }

    public function test_it_rejects_weak_passwords(): void
    {
        $user = User::factory()->create();

        $this->actingAsApi($user)
            ->putJson("/api/user/{$user->id}/password", $this->passwordPayload(new: 'Password1'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_password']);
    }

    /**
     * @return array<string, string>
     */
    private function passwordPayload(string $old = 'test', string $new = 'Kx9mP2vLqW8n'): array
    {
        return [
            'old_password' => $old,
            'new_password' => $new,
            'confirm_password' => $new,
        ];
    }

    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
