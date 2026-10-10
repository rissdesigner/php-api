<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Enums\LogVisibility;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\LostReason;
use App\Models\SaleLog;
use App\Models\Status;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpportunitiesCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_write_routes_require_authentication(): void
    {
        $this->postJson('/api/opportunity', [])->assertUnauthorized();
        $this->putJson('/api/opportunity/1', [])->assertUnauthorized();
        $this->deleteJson('/api/opportunity/1')->assertUnauthorized();
    }

    public function test_it_creates_shows_updates_and_deletes_an_opportunity(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $statusId = Status::query()->where('code', 'OPP_PROSPECTING')->value('id');

        $create = $this->actingAsApi($actor)->postJson('/api/opportunity', [
            'contact_id' => $contact->id,
            'name' => 'Enterprise deal',
            'currency_id' => $mxn->id,
            'amount' => 15000,
            'user_id' => $actor->id,
            'status_id' => $statusId,
            'description' => 'Initial scope',
            'score' => 4,
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.name', 'Enterprise deal')
            ->assertJsonPath('data.amount', '15000.00');

        $create->assertJsonPath('data.sale_id', $create->json('data.sale.id'))
            ->assertJsonPath('data.sale_slug', $create->json('data.sale.slug'));

        $opportunityId = $create->json('data.id');

        $this->actingAsApi($actor)
            ->getJson('/api/opportunities?filter[id]='.$opportunityId)
            ->assertOk()
            ->assertJsonPath('data.0.sale_id', $create->json('data.sale_id'))
            ->assertJsonPath('data.0.sale_slug', $create->json('data.sale_slug'))
            ->assertJsonPath('data.0.sale.id', $create->json('data.sale.id'))
            ->assertJsonPath('data.0.sale.user', $actor->only(['id', 'name', 'login']));

        $this->actingAsApi($actor)
            ->getJson("/api/opportunity/{$opportunityId}")
            ->assertOk()
            ->assertJsonPath('data.slug', $create->json('data.slug'));

        $this->actingAsApi($actor)
            ->putJson("/api/opportunity/{$opportunityId}", [
                'name' => 'Updated deal',
                'currency_id' => $mxn->id,
                'amount' => 18000,
                'user_id' => $actor->id,
                'description' => 'Expanded scope',
                'score' => 5,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated deal')
            ->assertJsonPath('data.amount', '18000.00');

        $this->actingAsApi($actor)
            ->deleteJson("/api/opportunity/{$opportunityId}", ['reason' => 'Duplicated record'])
            ->assertOk();

        $this->assertSoftDeleted('opportunities', ['id' => $opportunityId]);
    }

    public function test_it_updates_opportunity_status_with_lost_reason(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $lostReason = LostReason::query()->where('code', 'price')->firstOrFail();
        $prospectingId = Status::query()->where('code', 'OPP_PROSPECTING')->value('id');

        $create = $this->actingAsApi($actor)->postJson('/api/opportunity', [
            'contact_id' => $contact->id,
            'name' => 'Deal to lose',
            'currency_id' => $mxn->id,
            'amount' => 9000,
            'user_id' => $actor->id,
            'status_id' => $prospectingId,
        ]);

        $opportunityId = $create->json('data.id');
        $saleId = $create->json('data.sale_id');

        $this->actingAsApi($actor)
            ->postJson("/api/opportunity/{$opportunityId}/status", [
                'status_id' => Status::query()->where('code', 'OPP_LOST')->value('id'),
                'lost_reason_id' => $lostReason->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.lost_reason_id', $lostReason->id)
            ->assertJsonPath('data.status.code', 'OPP_LOST');

        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $saleId,
            'name' => 'Prospecting => Lost',
            'type' => LogVisibility::Public->value,
            'created_by' => $actor->id,
        ]);
    }

    public function test_status_change_uses_spanish_names_for_spanish_users(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        $create = $this->actingAsApi($actor)->postJson('/api/opportunity', [
            'contact_id' => $contact->id,
            'name' => 'Deal',
            'currency_id' => $mxn->id,
            'amount' => 1000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
        ]);

        $this->actingAsApi($actor)
            ->postJson("/api/opportunity/{$create->json('data.id')}/status", [
                'status_id' => Status::query()->where('code', 'OPP_NEGOTIATION')->value('id'),
            ])
            ->assertOk();

        $this->assertSame(
            'Prospección => Negociación',
            SaleLog::query()->where('sale_id', $create->json('data.sale_id'))->value('name')
        );
    }

    public function test_unchanged_opportunity_status_does_not_write_a_sale_log(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $statusId = Status::query()->where('code', 'OPP_PROSPECTING')->value('id');

        $create = $this->actingAsApi($actor)->postJson('/api/opportunity', [
            'contact_id' => $contact->id,
            'name' => 'Same status',
            'currency_id' => $mxn->id,
            'amount' => 1000,
            'user_id' => $actor->id,
            'status_id' => $statusId,
        ]);

        $this->actingAsApi($actor)
            ->postJson("/api/opportunity/{$create->json('data.id')}/status", [
                'status_id' => $statusId,
            ])
            ->assertOk();

        $this->assertSame(0, SaleLog::query()->where('sale_id', $create->json('data.sale_id'))->count());
    }

    public function test_it_filters_the_opportunity_list(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'name' => 'Acme Corp']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $statusId = Status::query()->where('code', 'OPP_PROSPECTING')->value('id');

        $create = $this->actingAsApi($actor)->postJson('/api/opportunity', [
            'contact_id' => $contact->id,
            'name' => 'Filterable deal',
            'currency_id' => $mxn->id,
            'amount' => 12345.67,
            'user_id' => $actor->id,
            'status_id' => $statusId,
            'score' => 4,
            'expected_close_date' => '2026-11-15',
        ]);

        $create->assertCreated();
        $saleSlug = $create->json('data.sale_slug');

        $this->actingAsApi($actor)
            ->getJson('/api/opportunities?filter[sale_slug]='.$saleSlug)
            ->assertOk()
            ->assertJsonPath('data.0.sale_slug', $saleSlug);

        $this->actingAsApi($actor)
            ->getJson('/api/opportunities?filter[amount]=12345&filter[score]=4&filter[currency_id]='.$mxn->id.'&filter[user_id]='.$actor->id)
            ->assertOk()
            ->assertJsonPath('data.0.amount', '12345.67');

        $this->actingAsApi($actor)
            ->getJson('/api/opportunities?filter[expected_close_date]=2026-11-01,2026-11-30')
            ->assertOk()
            ->assertJsonPath('data.0.id', $create->json('data.id'));
    }

    public function test_store_attaches_existing_and_new_tags(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $enterprise = Tag::query()->where('name', 'Enterprise')->where('type', 'opportunity')->firstOrFail();
        Tag::query()->create([
            'name' => 'Priority',
            'name_spanish' => 'Prioridad contacto',
            'type' => 'contact',
        ]);

        $create = $this->actingAsApi($actor)->postJson('/api/opportunity', [
            'contact_id' => $contact->id,
            'name' => 'Tagged deal',
            'currency_id' => $mxn->id,
            'amount' => 2000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
            'tags' => ['  enterprise ', 'Enterprise', 'Priority'],
        ]);

        $create->assertCreated();
        $opportunityId = $create->json('data.id');
        $tags = collect($create->json('data.tags'));

        $this->assertCount(2, $tags);
        $this->assertEqualsCanonicalizing(
            ['Enterprise', 'Priority'],
            $tags->pluck('name')->all()
        );
        $this->assertSame($enterprise->id, $tags->firstWhere('name', 'Enterprise')['id']);
        $this->assertSame('opportunity', $tags->firstWhere('name', 'Priority')['type']);
        $this->assertSame('Priority', $tags->firstWhere('name', 'Priority')['name_spanish']);

        $this->assertDatabaseHas('tags', [
            'name' => 'Priority',
            'name_spanish' => 'Priority',
            'type' => 'opportunity',
            'created_by' => $actor->id,
        ]);
        $this->assertSame(1, Tag::query()->where('type', 'opportunity')->whereRaw('LOWER(name) = ?', ['enterprise'])->count());
        $this->assertDatabaseHas('opportunity_tags', [
            'opportunity_id' => $opportunityId,
            'tag_id' => $enterprise->id,
        ]);
    }

    public function test_update_replaces_tags_only_when_the_key_is_present(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $enterprise = Tag::query()->where('name', 'Enterprise')->where('type', 'opportunity')->firstOrFail();
        $hotLead = Tag::query()->where('name', 'Hot lead')->where('type', 'opportunity')->firstOrFail();

        $create = $this->actingAsApi($actor)->postJson('/api/opportunity', [
            'contact_id' => $contact->id,
            'name' => 'Tagged deal',
            'currency_id' => $mxn->id,
            'amount' => 2000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
            'tags' => ['Enterprise', 'Hot lead'],
        ]);

        $opportunityId = $create->json('data.id');

        $this->actingAsApi($actor)
            ->putJson("/api/opportunity/{$opportunityId}", [
                'name' => 'Renamed deal',
                'currency_id' => $mxn->id,
                'amount' => 2500,
                'user_id' => $actor->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed deal');

        $this->assertDatabaseHas('opportunity_tags', [
            'opportunity_id' => $opportunityId,
            'tag_id' => $enterprise->id,
        ]);
        $this->assertDatabaseHas('opportunity_tags', [
            'opportunity_id' => $opportunityId,
            'tag_id' => $hotLead->id,
        ]);

        $replaced = $this->actingAsApi($actor)
            ->putJson("/api/opportunity/{$opportunityId}", [
                'name' => 'Renamed deal',
                'currency_id' => $mxn->id,
                'amount' => 2500,
                'user_id' => $actor->id,
                'tags' => ['Hot lead'],
            ]);

        $replaced->assertOk();
        $this->assertSame(['Hot lead'], collect($replaced->json('data.tags'))->pluck('name')->all());
        $this->assertDatabaseMissing('opportunity_tags', [
            'opportunity_id' => $opportunityId,
            'tag_id' => $enterprise->id,
        ]);
        $this->assertDatabaseHas('opportunity_tags', [
            'opportunity_id' => $opportunityId,
            'tag_id' => $hotLead->id,
        ]);
    }

    public function test_blank_tags_are_rejected(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        $this->actingAsApi($actor)->postJson('/api/opportunity', [
            'contact_id' => $contact->id,
            'name' => 'Invalid tags',
            'currency_id' => $mxn->id,
            'amount' => 100,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
            'tags' => ['   '],
        ])->assertUnprocessable()->assertJsonValidationErrors(['tags.0']);
    }

    public function test_the_opportunity_seller_owns_the_sale(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $seller = User::factory()->create();
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $payload = [
            'contact_id' => $contact->id,
            'name' => 'Enterprise deal',
            'currency_id' => $mxn->id,
            'amount' => 15000,
            'user_id' => $seller->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
        ];

        $create = $this->actingAsApi($actor)->postJson('/api/opportunity', $payload)->assertCreated();
        $this->assertDatabaseHas('sales', ['id' => $create->json('data.sale_id'), 'user_id' => $seller->id]);
        $this->assertSame(0, SaleLog::query()->where('sale_id', $create->json('data.sale_id'))->count());

        $this->actingAsApi($actor)
            ->putJson('/api/opportunity/'.$create->json('data.id'), [
                'name' => 'Enterprise deal',
                'currency_id' => $mxn->id,
                'amount' => 15000,
                'user_id' => $actor->id,
            ])
            ->assertOk();
        $this->assertDatabaseHas('sales', ['id' => $create->json('data.sale_id'), 'user_id' => $actor->id]);
        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $create->json('data.sale_id'),
            'name' => "Owner changed from {$seller->name} to {$actor->name}",
            'created_by' => $actor->id,
        ]);
    }

    public function test_owner_change_log_uses_spanish_for_spanish_users_and_skips_unchanged_owner(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => Language::Spanish]);
        $seller = User::factory()->create();
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $payload = [
            'name' => 'Enterprise deal',
            'currency_id' => $mxn->id,
            'amount' => 15000,
            'user_id' => $actor->id,
        ];
        $create = $this->actingAsApi($actor)->postJson('/api/opportunity', [
            ...$payload,
            'contact_id' => $contact->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
        ])->assertCreated();
        $saleId = $create->json('data.sale_id');

        $this->actingAsApi($actor)->putJson('/api/opportunity/'.$create->json('data.id'), $payload)->assertOk();
        $this->assertSame(0, SaleLog::query()->where('sale_id', $saleId)->count());

        $this->actingAsApi($actor)
            ->putJson('/api/opportunity/'.$create->json('data.id'), [...$payload, 'user_id' => $seller->id])
            ->assertOk();
        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $saleId,
            'name' => "El propietario cambió de {$actor->name} a {$seller->name}",
        ]);
        $this->assertSame(1, SaleLog::query()->where('sale_id', $saleId)->count());
    }

    public function test_user_without_permission_is_forbidden(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/opportunities')
            ->assertForbidden();
    }

    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
