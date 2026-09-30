<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatusesCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_write_routes_require_authentication(): void
    {
        $status = Status::query()->where('code', 'CN_NEW')->firstOrFail();

        $this->postJson('/api/status', [])->assertUnauthorized();
        $this->getJson("/api/status/{$status->id}")->assertUnauthorized();
        $this->putJson("/api/status/{$status->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/status/{$status->id}")->assertUnauthorized();
    }

    public function test_user_without_get_statuses_permission_is_forbidden(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->grantPermission($user, 'GET_CONTACTS');

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/statuses')
            ->assertForbidden();
    }

    public function test_get_contacts_permission_allows_statuses_by_type(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->grantPermission($user, 'GET_CONTACTS');

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/statuses/contact')
            ->assertOk()
            ->assertJsonCount(10, 'data');
    }

    public function test_it_creates_updates_and_deletes_a_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $admin->createToken('api')->plainTextToken;

        $create = $this->withToken($token)->postJson('/api/status', [
            'code' => 'opp_custom',
            'name' => 'Custom stage',
            'name_spanish' => 'Etapa personalizada',
            'order' => 99,
            'priority' => 99,
            'color' => '#111111',
            'type' => 'opportunity',
            'status' => 'active',
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.code', 'opp_custom')
            ->assertJsonPath('data.color', '#111111')
            ->assertJsonPath('data.type', 'opportunity');

        $statusId = $create->json('data.id');

        $this->withToken($token)
            ->putJson("/api/status/{$statusId}", ['name' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated');

        $this->withToken($token)
            ->deleteJson("/api/status/{$statusId}")
            ->assertOk()
            ->assertJsonPath('message', __('Deleted.'));

        $this->assertSoftDeleted('statuses', ['id' => $statusId]);
    }

    public function test_it_cannot_delete_a_status_in_use(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $status = Status::query()->where('code', 'CN_NEW')->firstOrFail();
        Contact::factory()->create(['status_id' => $status->id]);

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->deleteJson("/api/status/{$status->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }
}
