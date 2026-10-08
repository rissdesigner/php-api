<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Enums\LogVisibility;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactStatusChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_changes_contact_status_and_writes_a_public_log(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $contact = Contact::factory()->create([
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'CN_NEW')->value('id'),
        ]);
        $client = Status::query()->where('code', 'CN_CLIENT')->firstOrFail();

        $response = $this->withToken($actor->createToken('api')->plainTextToken)
            ->postJson("/api/contact/{$contact->id}/status", [
                'status_id' => $client->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.status_id', $client->id)
            ->assertJsonPath('data.status.code', 'CN_CLIENT')
            ->assertJsonPath('data.status.color', '#10B981')
            ->assertJsonPath('data.status.status', 'completed');

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'status_id' => $client->id,
        ]);

        $this->assertDatabaseHas('contact_logs', [
            'contact_id' => $contact->id,
            'name' => 'New => Client',
            'type' => LogVisibility::Public->value,
            'created_by' => $actor->id,
        ]);
    }

    public function test_updating_contact_status_writes_a_log(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $contact = Contact::factory()->create([
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'CN_NEW')->value('id'),
        ]);
        $client = Status::query()->where('code', 'CN_CLIENT')->firstOrFail();
        $token = $actor->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/contact/{$contact->id}", ['status_id' => $client->id])
            ->assertOk()
            ->assertJsonPath('data.status.code', 'CN_CLIENT');

        $this->withToken($token)
            ->putJson("/api/contact/{$contact->id}", ['status_id' => $client->id, 'name' => 'Renamed'])
            ->assertOk();

        $this->assertSame(
            ['New => Client'],
            ContactLog::query()->where('contact_id', $contact->id)->pluck('name')->all()
        );
    }

    public function test_status_change_uses_spanish_names_for_spanish_users(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);
        $contact = Contact::factory()->create([
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'CN_NEW')->value('id'),
        ]);
        $client = Status::query()->where('code', 'CN_CLIENT')->firstOrFail();

        $this->withToken($actor->createToken('api')->plainTextToken)
            ->postJson("/api/contact/{$contact->id}/status", [
                'status_id' => $client->id,
            ])
            ->assertOk();

        $this->assertSame(
            'Nuevo => Cliente',
            ContactLog::query()->where('contact_id', $contact->id)->value('name')
        );
    }

    public function test_status_change_requires_put_contact_id_permission(): void
    {
        $actor = User::factory()->create(['role' => 'user']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $client = Status::query()->where('code', 'CN_CLIENT')->firstOrFail();

        $this->withToken($actor->createToken('api')->plainTextToken)
            ->postJson("/api/contact/{$contact->id}/status", [
                'status_id' => $client->id,
            ])
            ->assertForbidden();
    }

    public function test_put_contact_id_permission_allows_status_change(): void
    {
        $actor = User::factory()->create(['role' => 'user']);
        $this->grantPermission($actor, 'PUT_CONTACT_ID');
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $client = Status::query()->where('code', 'CN_CLIENT')->firstOrFail();

        $this->withToken($actor->createToken('api')->plainTextToken)
            ->postJson("/api/contact/{$contact->id}/status", [
                'status_id' => $client->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.status_id', $client->id);
    }
}
