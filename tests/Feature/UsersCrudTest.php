<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Address;
use App\Models\Permission;
use App\Models\Profile;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class UsersCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_write_routes_require_authentication(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/user', [])->assertUnauthorized();
        $this->putJson("/api/user/{$user->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/user/{$user->id}")->assertUnauthorized();
        $this->postJson("/api/user/{$user->id}/image")->assertUnauthorized();
        $this->deleteJson("/api/user/{$user->id}/image")->assertUnauthorized();
        $this->putJson("/api/user/{$user->id}/password")->assertUnauthorized();
    }

    public function test_it_creates_a_user_with_address_and_access(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $profile = Profile::factory()->create();
        $permission = Permission::factory()->create();
        $state = State::factory()->create();

        $response = $this->actingAsApi($actor)->postJson('/api/user', [
            ...$this->userPayload(),
            'profile_ids' => [$profile->id],
            'permission_ids' => [$permission->id],
            'address' => $this->addressPayload($state),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Ada Lovelace')
            ->assertJsonPath('data.login', 'ada')
            ->assertJsonPath('data.updated_by', $actor->id)
            ->assertJsonPath('data.profiles.0.id', $profile->id)
            ->assertJsonPath('data.permissions.0.id', $permission->id)
            ->assertJsonCount(1, 'data.address')
            ->assertJsonPath('data.address.0.city', 'Austin')
            ->assertJsonPath('data.address.0.updated_by', $actor->id);

        $created = User::query()->where('login', 'ada')->first();

        $this->assertNotNull($created);
        $this->assertTrue(Hash::check('secret12', $created->password));
        $this->assertSame($actor->id, $created->updated_by);
        $this->assertTrue($created->profiles->contains($profile));
        $this->assertTrue($created->permissions->contains($permission));
    }

    public function test_it_rejects_duplicate_login_and_email(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['login' => 'ada', 'email' => 'ada@example.com']);

        $this->actingAsApi($actor)
            ->postJson('/api/user', $this->userPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['login', 'email']);
    }

    public function test_it_rejects_login_and_email_that_differ_only_in_case(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['login' => 'ada', 'email' => 'ada@example.com']);

        $this->actingAsApi($actor)
            ->postJson('/api/user', [...$this->userPayload(), 'login' => 'ADA', 'email' => 'Ada@Example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['login', 'email']);
    }

    public function test_it_stores_login_and_email_in_lowercase(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($actor)
            ->postJson('/api/user', [...$this->userPayload(), 'login' => ' Ada ', 'email' => 'Ada@Example.com'])
            ->assertCreated()
            ->assertJsonPath('data.login', 'ada')
            ->assertJsonPath('data.email', 'ada@example.com');
    }

    public function test_it_rejects_unknown_profile_and_permission_ids(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($actor)
            ->postJson('/api/user', [
                ...$this->userPayload(),
                'profile_ids' => [999],
                'permission_ids' => [888],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['profile_ids.0', 'permission_ids.0']);
    }

    public function test_partial_update_does_not_change_omitted_fields(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create([
            'name' => 'Original',
            'notes' => 'Keep me',
            'language' => Language::English,
        ]);

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", ['name' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated')
            ->assertJsonPath('data.notes', 'Keep me')
            ->assertJsonPath('data.language', 'English')
            ->assertJsonPath('data.updated_by', $actor->id);

        $this->assertTrue(Hash::check('test', $user->fresh()->password));
    }

    public function test_it_rejects_invalid_address_type(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $state = State::factory()->create();

        $this->actingAsApi($actor)
            ->postJson('/api/user', [
                ...$this->userPayload(),
                'address' => [...$this->addressPayload($state), 'type' => 'business'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['address.type']);
    }

    public function test_password_cannot_be_changed_via_user_update(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", ['password' => 'newpass12'])
            ->assertOk();

        $this->assertTrue(Hash::check('test', $user->fresh()->password));
    }

    public function test_address_null_unlinks_the_user_address(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $state = State::factory()->create();
        $user = User::factory()->create();

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", ['address' => $this->addressPayload($state)])
            ->assertOk()
            ->assertJsonCount(1, 'data.address');

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", ['address' => null])
            ->assertOk()
            ->assertJsonPath('data.address', []);

        $this->assertNull($user->fresh()->address_id);
    }

    public function test_address_id_must_be_the_users_current_address(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $state = State::factory()->create();
        $user = User::factory()->create(['address_id' => Address::factory()->create()->id]);
        $otherAddress = Address::factory()->create(['city' => 'Elsewhere']);
        User::factory()->create(['address_id' => $otherAddress->id]);

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", [
                'address' => ['id' => $otherAddress->id, ...$this->addressPayload($state)],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['address.id']);

        $this->assertSame('Elsewhere', $otherAddress->fresh()->city);

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", [
                'address' => ['id' => $user->address_id, ...$this->addressPayload($state)],
            ])
            ->assertOk()
            ->assertJsonPath('data.address.0.id', $user->address_id)
            ->assertJsonPath('data.address.0.city', 'Austin');
    }

    public function test_empty_access_arrays_detach_pivots(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $profile = Profile::factory()->create();
        $permission = Permission::factory()->create();
        $user = User::factory()->create();
        $user->profiles()->sync([$profile->id]);
        $user->permissions()->sync([$permission->id]);

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", [
                'profile_ids' => [],
                'permission_ids' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.profiles', [])
            ->assertJsonPath('data.permissions', []);

        $this->assertDatabaseMissing('profile_user', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('permission_user', ['user_id' => $user->id]);
    }

    public function test_it_soft_deletes_a_user_and_revokes_tokens(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $user = User::factory()->create();
        $user->createToken('api');

        $this->actingAsApi($actor)
            ->deleteJson("/api/user/{$user->id}", ['reason' => 'Duplicated record'])
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->assertSoftDeleted('users', ['id' => $user->id, 'deleted_reason' => 'Duplicated record']);
        $this->assertSame($actor->id, $user->fresh()->updated_by);
        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $user->id)->count());

        $this->actingAsApi($actor)
            ->getJson("/api/user/{$user->id}")
            ->assertNotFound();
    }

    public function test_deleting_a_user_requires_a_reason(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $user = User::factory()->create();

        $this->actingAsApi($actor)
            ->deleteJson("/api/user/{$user->id}", ['reason' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->assertNotSoftDeleted($user);
    }

    public function test_changing_email_clears_email_verified_at(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create([
            'email' => 'old@example.com',
            'email_verified_at' => now(),
        ]);

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", ['email' => 'new@example.com'])
            ->assertOk()
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonPath('data.email_verified_at', null);

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_same_email_keeps_email_verified_at(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create([
            'email' => 'same@example.com',
            'email_verified_at' => now()->subDay(),
        ]);
        $verifiedAt = $user->email_verified_at;

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", [
                'email' => 'same@example.com',
                'name' => 'Still Same',
            ])
            ->assertOk();

        $this->assertEquals($verifiedAt, $user->fresh()->email_verified_at);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(): array
    {
        return [
            'name' => 'Ada Lovelace',
            'login' => 'ada',
            'role' => 'user',
            'email' => 'ada@example.com',
            'password' => 'secret12',
            'job_title' => 'Engineer',
            'language' => 'English',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function addressPayload(State $state): array
    {
        return [
            'type' => 'home',
            'line_1' => '1 Main St',
            'line_2' => null,
            'neighborhood' => null,
            'city' => 'Austin',
            'municipality' => null,
            'zip_code' => '78701',
            'country_id' => $state->country_id,
            'state_id' => $state->id,
        ];
    }

    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
