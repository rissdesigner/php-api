<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Enums\LogPriority;
use App\Enums\LogReaction;
use App\Enums\LogVisibility;
use App\Models\User;
use App\Models\UserLog;
use App\Models\UserLogReaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserLogsCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_user_log_routes_require_authentication(): void
    {
        $user = User::factory()->create();
        $log = UserLog::factory()->create(['user_id' => $user->id]);

        $this->getJson("/api/user/{$user->id}/logs")->assertUnauthorized();
        $this->postJson("/api/user/{$user->id}/log", [])->assertUnauthorized();
        $this->getJson("/api/user/{$user->id}/log/{$log->id}")->assertUnauthorized();
        $this->putJson("/api/user/{$user->id}/log/{$log->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/user/{$user->id}/log/{$log->id}")->assertUnauthorized();
    }

    public function test_it_creates_updates_and_deletes_a_user_log(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $subject = User::factory()->create();

        $create = $this->actingAsApi($actor)->postJson("/api/user/{$subject->id}/log", [
            'name' => 'Performance review',
            'type' => LogVisibility::Public->value,
            'priority' => LogPriority::Medium->value,
            'score' => 3,
            'description' => 'Quarterly review',
            'comment' => 'Needs follow-up on goals.',
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.name', 'Performance review')
            ->assertJsonPath('data.user_id', $subject->id)
            ->assertJsonPath('data.created_by', $actor->id);

        $logId = $create->json('data.id');

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$subject->id}/log/{$logId}", [
                'comment' => 'Updated follow-up notes.',
            ])
            ->assertOk()
            ->assertJsonPath('data.comment', 'Updated follow-up notes.')
            ->assertJsonPath('data.updated_by_name', $actor->name)
            ->assertJsonPath('data.updated_by_login', $actor->login);

        $this->actingAsApi($actor)
            ->deleteJson("/api/user/{$subject->id}/log/{$logId}")
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->assertSoftDeleted('user_logs', ['id' => $logId]);
    }

    public function test_owner_sees_public_and_own_private_user_logs(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $subject = User::factory()->create();

        UserLog::factory()->create([
            'user_id' => $subject->id,
            'type' => LogVisibility::Public,
            'created_by' => $owner->id,
            'name' => 'Public user note',
        ]);

        UserLog::factory()->create([
            'user_id' => $subject->id,
            'type' => LogVisibility::Private,
            'created_by' => $owner->id,
            'name' => 'Private user note',
        ]);

        $this->actingAsApi($owner)
            ->getJson("/api/user/{$subject->id}/logs")
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_other_user_sees_only_public_user_logs(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'admin']);
        $subject = User::factory()->create();

        UserLog::factory()->create([
            'user_id' => $subject->id,
            'type' => LogVisibility::Public,
            'created_by' => $owner->id,
            'name' => 'Public user note',
        ]);

        UserLog::factory()->create([
            'user_id' => $subject->id,
            'type' => LogVisibility::Private,
            'created_by' => $owner->id,
            'name' => 'Private user note',
        ]);

        $this->actingAsApi($other)
            ->getJson("/api/user/{$subject->id}/logs")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_it_stores_and_deletes_user_log_attachments(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $subject = User::factory()->create();
        $log = UserLog::factory()->create([
            'user_id' => $subject->id,
            'type' => LogVisibility::Public,
            'created_by' => $actor->id,
        ]);

        $response = $this->actingAsApi($actor)
            ->post("/api/user/{$subject->id}/log/{$log->id}/attachment", [
                'file' => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf'),
            ]);

        $response->assertOk()->assertJsonCount(1, 'data.attachments');

        $attachmentId = $response->json('data.attachments.0.id');
        $path = $response->json('data.attachments.0.path');

        Storage::disk('public')->assertExists($path);

        $this->actingAsApi($actor)
            ->deleteJson("/api/user/{$subject->id}/log/{$log->id}/attachment/{$attachmentId}")
            ->assertOk()
            ->assertJsonCount(0, 'data.attachments');

        $this->assertSoftDeleted('user_log_attachments', ['id' => $attachmentId]);
    }

    public function test_it_upserts_and_removes_user_log_reactions(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $subject = User::factory()->create();
        $log = UserLog::factory()->create([
            'user_id' => $subject->id,
            'type' => LogVisibility::Public,
            'created_by' => $actor->id,
        ]);

        $this->actingAsApi($actor)
            ->postJson("/api/user/{$subject->id}/log/{$log->id}/reaction", [
                'reaction' => LogReaction::Like->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.likes', 1)
            ->assertJsonPath('data.viewer_reaction', 'like');

        $this->assertSame(1, UserLogReaction::query()->where('user_log_id', $log->id)->count());

        $this->actingAsApi($actor)
            ->deleteJson("/api/user/{$subject->id}/log/{$log->id}/reaction")
            ->assertOk()
            ->assertJsonPath('data.viewer_reaction', null);

        $this->assertSame(0, UserLogReaction::query()->where('user_log_id', $log->id)->count());
    }

    public function test_non_owner_cannot_update_or_delete_public_user_log(): void
    {
        $author = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $other = User::factory()->create(['language' => Language::English]);
        $subject = User::factory()->create();
        $log = UserLog::factory()->create([
            'user_id' => $subject->id,
            'type' => LogVisibility::Public,
            'created_by' => $author->id,
        ]);

        $this->actingAsApi($other)
            ->putJson("/api/user/{$subject->id}/log/{$log->id}", ['name' => 'Hacked'])
            ->assertForbidden();

        $this->actingAsApi($other)
            ->deleteJson("/api/user/{$subject->id}/log/{$log->id}")
            ->assertForbidden();
    }

    public function test_admin_can_update_and_delete_another_users_public_user_log(): void
    {
        $author = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $admin = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $subject = User::factory()->create();
        $log = UserLog::factory()->create([
            'user_id' => $subject->id,
            'type' => LogVisibility::Public,
            'created_by' => $author->id,
        ]);

        $this->actingAsApi($admin)
            ->putJson("/api/user/{$subject->id}/log/{$log->id}", ['name' => 'Admin edit'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Admin edit');

        $this->actingAsApi($admin)
            ->deleteJson("/api/user/{$subject->id}/log/{$log->id}")
            ->assertOk();
    }

    public function test_private_user_reply_is_hidden_from_other_users_in_index(): void
    {
        $author = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'admin']);
        $subject = User::factory()->create();

        $parent = UserLog::factory()->create([
            'user_id' => $subject->id,
            'type' => LogVisibility::Public,
            'created_by' => $author->id,
        ]);

        UserLog::factory()->create([
            'user_id' => $subject->id,
            'parent_id' => $parent->id,
            'type' => LogVisibility::Private,
            'created_by' => $author->id,
        ]);

        $this->actingAsApi($other)
            ->getJson("/api/user/{$subject->id}/logs?filter[parent_id]={$parent->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_it_lists_user_log_reactions_by_type(): void
    {
        $author = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $liker = User::factory()->create(['language' => Language::English, 'login' => 'anna']);
        $subject = User::factory()->create();
        $log = UserLog::factory()->create([
            'user_id' => $subject->id,
            'type' => LogVisibility::Public,
            'created_by' => $author->id,
        ]);

        UserLogReaction::query()->create([
            'user_log_id' => $log->id,
            'user_id' => $liker->id,
            'reaction' => LogReaction::Like,
        ]);

        $this->actingAsApi($author)
            ->getJson("/api/user/{$subject->id}/log/{$log->id}/reactions?reaction=like")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_login', 'anna');
    }

    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
