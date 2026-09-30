<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Enums\LogPriority;
use App\Enums\LogReaction;
use App\Enums\LogVisibility;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\ContactLogReaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContactLogsCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_contact_log_routes_require_authentication(): void
    {
        $contact = Contact::factory()->create();
        $log = ContactLog::factory()->create(['contact_id' => $contact->id]);

        $this->getJson("/api/contact/{$contact->id}/logs")->assertUnauthorized();
        $this->postJson("/api/contact/{$contact->id}/log", [])->assertUnauthorized();
        $this->getJson("/api/contact/{$contact->id}/log/{$log->id}")->assertUnauthorized();
        $this->putJson("/api/contact/{$contact->id}/log/{$log->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/contact/{$contact->id}/log/{$log->id}")->assertUnauthorized();
    }

    public function test_it_creates_updates_and_deletes_a_contact_log(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $contact = Contact::factory()->create();

        $create = $this->actingAsApi($actor)->postJson("/api/contact/{$contact->id}/log", [
            'name' => 'Follow up call',
            'type' => LogVisibility::Public->value,
            'priority' => LogPriority::High->value,
            'score' => 4,
            'description' => 'Short summary',
            'comment' => 'Detailed notes about the contact.',
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.name', 'Follow up call')
            ->assertJsonPath('data.type', 'public')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.score', 4)
            ->assertJsonPath('data.created_by', $actor->id);

        $logId = $create->json('data.id');

        $this->actingAsApi($actor)
            ->putJson("/api/contact/{$contact->id}/log/{$logId}", [
                'name' => 'Updated follow up',
                'priority' => LogPriority::Low->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated follow up')
            ->assertJsonPath('data.priority', 'low')
            ->assertJsonPath('data.updated_by', $actor->id)
            ->assertJsonPath('data.updated_by_name', $actor->name)
            ->assertJsonPath('data.updated_by_login', $actor->login);

        $this->actingAsApi($actor)
            ->deleteJson("/api/contact/{$contact->id}/log/{$logId}")
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->assertSoftDeleted('contact_logs', ['id' => $logId]);
    }

    public function test_owner_sees_public_and_own_private_contact_logs(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create();

        ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Public,
            'created_by' => $owner->id,
            'name' => 'Public note',
        ]);

        ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Private,
            'created_by' => $owner->id,
            'name' => 'Private note',
        ]);

        $this->actingAsApi($owner)
            ->getJson("/api/contact/{$contact->id}/logs")
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_other_user_sees_only_public_contact_logs(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create();

        ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Public,
            'created_by' => $owner->id,
            'name' => 'Public note',
        ]);

        ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Private,
            'created_by' => $owner->id,
            'name' => 'Private note',
        ]);

        $this->actingAsApi($other)
            ->getJson("/api/contact/{$contact->id}/logs")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Public note');
    }

    public function test_private_log_is_hidden_from_other_users_on_show(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create();

        $log = ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Private,
            'created_by' => $owner->id,
        ]);

        $this->actingAsApi($other)
            ->getJson("/api/contact/{$contact->id}/log/{$log->id}")
            ->assertNotFound();
    }

    public function test_it_creates_a_reply_with_valid_parent(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $contact = Contact::factory()->create();
        $parent = ContactLog::factory()->create(['contact_id' => $contact->id]);

        $this->actingAsApi($actor)
            ->postJson("/api/contact/{$contact->id}/log", [
                'parent_id' => $parent->id,
                'name' => 'Reply note',
                'type' => LogVisibility::Public->value,
                'priority' => LogPriority::Medium->value,
            ])
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $parent->id);
    }

    public function test_it_rejects_invalid_parent_for_contact(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $contact = Contact::factory()->create();
        $otherContact = Contact::factory()->create();
        $foreignParent = ContactLog::factory()->create(['contact_id' => $otherContact->id]);

        $this->actingAsApi($actor)
            ->postJson("/api/contact/{$contact->id}/log", [
                'parent_id' => $foreignParent->id,
                'name' => 'Invalid reply',
                'type' => LogVisibility::Public->value,
                'priority' => LogPriority::Medium->value,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);
    }

    public function test_it_stores_and_deletes_attachments(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $contact = Contact::factory()->create();
        $log = ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Public,
            'created_by' => $actor->id,
        ]);

        $response = $this->actingAsApi($actor)
            ->post("/api/contact/{$contact->id}/log/{$log->id}/attachment", [
                'file' => UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf'),
            ]);

        $response->assertOk()->assertJsonCount(1, 'data.attachments');

        $attachmentId = $response->json('data.attachments.0.id');
        $path = $response->json('data.attachments.0.path');

        Storage::disk('public')->assertExists($path);

        $this->actingAsApi($actor)
            ->deleteJson("/api/contact/{$contact->id}/log/{$log->id}/attachment/{$attachmentId}")
            ->assertOk()
            ->assertJsonCount(0, 'data.attachments');

        Storage::disk('public')->assertMissing($path);
        $this->assertSoftDeleted('contact_log_attachments', ['id' => $attachmentId]);
    }

    public function test_it_upserts_and_removes_reactions(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $contact = Contact::factory()->create();
        $log = ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Public,
            'created_by' => $actor->id,
        ]);

        $this->actingAsApi($actor)
            ->postJson("/api/contact/{$contact->id}/log/{$log->id}/reaction", [
                'reaction' => LogReaction::Like->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.likes', 1)
            ->assertJsonPath('data.viewer_reaction', 'like');

        $this->actingAsApi($actor)
            ->postJson("/api/contact/{$contact->id}/log/{$log->id}/reaction", [
                'reaction' => LogReaction::Dislike->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.dislikes', 1)
            ->assertJsonPath('data.summary.likes', 0)
            ->assertJsonPath('data.viewer_reaction', 'dislike');

        $this->assertSame(1, ContactLogReaction::query()->where('contact_log_id', $log->id)->count());

        $this->actingAsApi($actor)
            ->deleteJson("/api/contact/{$contact->id}/log/{$log->id}/reaction")
            ->assertOk()
            ->assertJsonPath('data.summary.dislikes', 0)
            ->assertJsonPath('data.viewer_reaction', null);

        $this->assertSame(0, ContactLogReaction::query()->where('contact_log_id', $log->id)->count());
    }

    public function test_log_from_other_contact_returns_not_found(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $contact = Contact::factory()->create();
        $otherContact = Contact::factory()->create();
        $log = ContactLog::factory()->create(['contact_id' => $otherContact->id]);

        $this->actingAsApi($actor)
            ->getJson("/api/contact/{$contact->id}/log/{$log->id}")
            ->assertNotFound();
    }

    public function test_non_owner_cannot_update_or_delete_public_log(): void
    {
        $author = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $other = User::factory()->create(['language' => Language::English]);
        $contact = Contact::factory()->create();
        $log = ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Public,
            'created_by' => $author->id,
        ]);

        $this->actingAsApi($other)
            ->putJson("/api/contact/{$contact->id}/log/{$log->id}", ['name' => 'Hacked'])
            ->assertForbidden();

        $this->actingAsApi($other)
            ->deleteJson("/api/contact/{$contact->id}/log/{$log->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('contact_logs', ['id' => $log->id, 'name' => $log->name]);
    }

    public function test_admin_can_update_and_delete_another_users_public_log(): void
    {
        $author = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $admin = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $contact = Contact::factory()->create();
        $log = ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Public,
            'created_by' => $author->id,
        ]);

        $this->actingAsApi($admin)
            ->putJson("/api/contact/{$contact->id}/log/{$log->id}", ['name' => 'Admin edit'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Admin edit');

        $this->actingAsApi($admin)
            ->deleteJson("/api/contact/{$contact->id}/log/{$log->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->assertSoftDeleted('contact_logs', ['id' => $log->id]);
    }

    public function test_private_reply_is_hidden_from_other_users(): void
    {
        $author = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create();

        $parent = ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Public,
            'created_by' => $author->id,
        ]);

        ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'parent_id' => $parent->id,
            'type' => LogVisibility::Private,
            'created_by' => $author->id,
            'name' => 'Private reply',
        ]);

        $this->actingAsApi($other)
            ->getJson("/api/contact/{$contact->id}/log/{$parent->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.replies');

        $this->actingAsApi($other)
            ->getJson("/api/contact/{$contact->id}/logs?filter[parent_id]={$parent->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_viewer_reaction_is_null_in_list_without_reaction(): void
    {
        $actor = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $contact = Contact::factory()->create();
        ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Public,
            'created_by' => $actor->id,
        ]);

        $this->actingAsApi($actor)
            ->getJson("/api/contact/{$contact->id}/logs")
            ->assertOk()
            ->assertJsonPath('data.0.viewer_reaction', null);
    }

    public function test_it_lists_reactions_by_type(): void
    {
        $author = User::factory()->create(['language' => Language::English, 'role' => 'admin']);
        $liker = User::factory()->create(['language' => Language::English, 'name' => 'Anna Kendrick', 'login' => 'anna']);
        $disliker = User::factory()->create(['language' => Language::English]);
        $contact = Contact::factory()->create();
        $log = ContactLog::factory()->create([
            'contact_id' => $contact->id,
            'type' => LogVisibility::Public,
            'created_by' => $author->id,
        ]);

        ContactLogReaction::query()->create([
            'contact_log_id' => $log->id,
            'user_id' => $liker->id,
            'reaction' => LogReaction::Like,
        ]);

        ContactLogReaction::query()->create([
            'contact_log_id' => $log->id,
            'user_id' => $disliker->id,
            'reaction' => LogReaction::Dislike,
        ]);

        $this->actingAsApi($author)
            ->getJson("/api/contact/{$contact->id}/log/{$log->id}/reactions?reaction=like")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $liker->id)
            ->assertJsonPath('data.0.user_name', 'Anna Kendrick')
            ->assertJsonPath('data.0.user_login', 'anna');
    }

    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
