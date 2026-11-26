<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EventsCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Contact $first;

    private Contact $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->first = Contact::factory()->create(['user_id' => $this->actor->id]);
        $this->second = Contact::factory()->create(['user_id' => $this->actor->id]);
    }

    public function test_routes_require_authentication(): void
    {
        $this->getJson('/api/events')->assertUnauthorized();
        $this->postJson('/api/event', [])->assertUnauthorized();
        $this->getJson('/api/event/1')->assertUnauthorized();
        $this->putJson('/api/event/1', [])->assertUnauthorized();
        $this->postJson('/api/event/1/status', [])->assertUnauthorized();
        $this->deleteJson('/api/event/1')->assertUnauthorized();
    }

    public function test_user_without_permission_is_forbidden(): void
    {
        $viewer = User::factory()->create(['role' => 'user']);

        $this->api($viewer)->getJson('/api/events')->assertForbidden();

        $this->grantPermission($viewer, 'GET_EVENTS');

        $this->api($viewer)->getJson('/api/events')->assertOk();
        $this->api($viewer)->postJson('/api/event', [])->assertForbidden();
    }

    public function test_event_types_catalog_is_listed(): void
    {
        $response = $this->api()->getJson('/api/event-types')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'code', 'name', 'name_spanish']]]);

        $this->assertEqualsCanonicalizing(
            ['call', 'message', 'email', 'meeting', 'task', 'other'],
            collect($response->json('data'))->pluck('code')->all()
        );

        $this->api()->getJson('/api/statuses/event')->assertOk()->assertJsonCount(4, 'data');
    }

    public function test_store_creates_the_event_for_its_contact(): void
    {
        $response = $this->storeEvent([
            'direction' => 'outbound',
            'end_at' => '2026-10-05 10:45:00',
        ])->assertCreated();

        $response->assertJsonPath('data.contact_id', $this->first->id)
            ->assertJsonPath('data.contact.name', $this->first->name)
            ->assertJsonPath('data.name', 'Kickoff')
            ->assertJsonPath('data.event_type.code', 'meeting')
            ->assertJsonPath('data.status.code', 'EV_PENDING')
            ->assertJsonPath('data.direction', 'outbound')
            ->assertJsonPath('data.duration_seconds', null)
            ->assertJsonPath('data.timer.running', false)
            ->assertJsonPath('data.minutes', 45)
            ->assertJsonPath('data.completed_at', null)
            ->assertJsonPath('data.user_id', $this->actor->id)
            ->assertJsonPath('data.updated_by', $this->actor->id);

        $this->assertSame('2026-10-05 10:45:00', Event::query()->findOrFail($response->json('data.id'))->end_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('events', ['id' => $response->json('data.id'), 'created_by' => $this->actor->id]);

        $this->api()->putJson('/api/event/'.$response->json('data.id'), $this->payload())
            ->assertOk()
            ->assertJsonPath('data.end_at', null)
            ->assertJsonPath('data.minutes', null);

        $this->api()->getJson('/api/contact/'.$this->first->id)
            ->assertOk()
            ->assertJsonPath('data.events.0.id', $response->json('data.id'))
            ->assertJsonPath('data.events.0.event_type.code', 'meeting');
    }

    public function test_events_get_a_sequential_folio_that_cannot_be_edited(): void
    {
        $year = now()->year;
        $first = $this->storeEvent()->assertCreated();
        $second = $this->storeEvent(['slug' => 'EV-1999-999999', 'start_at' => '2026-10-05 11:00:00'])->assertCreated();

        $first->assertJsonPath('data.slug', sprintf('EV-%d-000001', $year));
        $second->assertJsonPath('data.slug', sprintf('EV-%d-000002', $year));

        $this->api()->putJson('/api/event/'.$first->json('data.id'), $this->payload(['slug' => 'EV-1999-999999']))
            ->assertOk()
            ->assertJsonPath('data.slug', sprintf('EV-%d-000001', $year));
        $this->api()->getJson('/api/events?filter[slug]='.$second->json('data.slug'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->json('data.id'));
    }

    public function test_update_moves_the_event_to_another_contact(): void
    {
        $id = $this->storeEvent()->json('data.id');

        $this->api()->putJson("/api/event/{$id}", $this->payload(['contact_id' => $this->second->id]))
            ->assertOk()
            ->assertJsonPath('data.contact_id', $this->second->id);

        $this->api()->getJson('/api/contact/'.$this->first->id)->assertOk()->assertJsonCount(0, 'data.events');
        $this->api()->getJson('/api/contact/'.$this->second->id)->assertOk()->assertJsonCount(1, 'data.events');
    }

    public function test_completing_an_event_sets_completed_at_and_records_the_outcome(): void
    {
        $id = $this->storeEvent(['event_type_id' => $this->typeId('call')])->json('data.id');

        $this->api()->putJson("/api/event/{$id}", $this->payload([
            'event_type_id' => $this->typeId('call'),
            'status_id' => $this->statusId('EV_COMPLETED'),
            'outcome' => 'interested',
            'notes' => 'Asked for a quote.',
        ]))->assertOk()
            ->assertJsonPath('data.status.code', 'EV_COMPLETED')
            ->assertJsonPath('data.outcome', 'interested')
            ->assertJsonPath('data.notes', 'Asked for a quote.');

        $completedAt = Event::query()->findOrFail($id)->completed_at;
        $this->assertNotNull($completedAt);

        $this->api()->putJson("/api/event/{$id}", $this->payload([
            'status_id' => $this->statusId('EV_COMPLETED'),
            'notes' => 'Edited later',
        ]))->assertUnprocessable()->assertJsonValidationErrors('status_id');

        $event = Event::query()->findOrFail($id);
        $this->assertEquals($completedAt, $event->completed_at);
        $this->assertSame('Asked for a quote.', $event->notes);
    }

    public function test_update_status_records_completion(): void
    {
        $id = $this->storeEvent()->json('data.id');

        $this->api()->postJson("/api/event/{$id}/status", [
            'status_id' => $this->statusId('EV_COMPLETED'),
            'completed_at' => '2026-10-07T06:38:59.508Z',
        ])->assertOk()
            ->assertJsonPath('data.status.code', 'EV_COMPLETED')
            ->assertJsonPath('data.contact_id', $this->first->id);

        $this->assertNotNull(Event::query()->findOrFail($id)->completed_at);
    }

    public function test_completed_events_keep_their_status(): void
    {
        $id = $this->storeEvent()->json('data.id');

        $this->api()->postJson("/api/event/{$id}/status", ['status_id' => $this->statusId('EV_COMPLETED')])
            ->assertOk()
            ->assertJsonPath('data.can_change_status', false);

        $this->api()->getJson("/api/event/{$id}")->assertOk()->assertJsonPath('data.can_change_status', false);

        $this->api()->postJson("/api/event/{$id}/status", ['status_id' => $this->statusId('EV_PENDING')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status_id');

        $this->api()->postJson("/api/event/{$id}/status", ['status_id' => $this->statusId('EV_COMPLETED')])
            ->assertOk();

        $event = Event::query()->with('status')->findOrFail($id);
        $this->assertSame('EV_COMPLETED', $event->status->code);
        $this->assertNotNull($event->completed_at);
    }

    public function test_cancelled_events_can_be_reopened(): void
    {
        $id = $this->storeEvent()->json('data.id');

        $this->api()->postJson("/api/event/{$id}/status", ['status_id' => $this->statusId('EV_CANCELLED')])
            ->assertOk()
            ->assertJsonPath('data.can_change_status', true);

        $this->api()->postJson("/api/event/{$id}/status", ['status_id' => $this->statusId('EV_PENDING')])
            ->assertOk()
            ->assertJsonPath('data.status.code', 'EV_PENDING');
    }

    public function test_update_status_rejects_statuses_of_other_types(): void
    {
        $id = $this->storeEvent()->json('data.id');

        $this->api()->postJson("/api/event/{$id}/status", [
            'status_id' => Status::query()->where('code', 'OPP_WON')->value('id'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['status_id']);
    }

    public function test_status_must_belong_to_events(): void
    {
        $this->storeEvent(['status_id' => Status::query()->where('code', 'OPP_WON')->value('id')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status_id']);
    }

    public function test_opportunity_sets_the_sale_and_must_match_it(): void
    {
        $first = $this->createOpportunity();
        $second = $this->createOpportunity();

        $this->storeEvent(['opportunity_id' => $first['id']])
            ->assertCreated()
            ->assertJsonPath('data.opportunity_id', $first['id'])
            ->assertJsonPath('data.sale_id', $first['sale_id'])
            ->assertJsonPath('data.opportunity.slug', $first['slug'])
            ->assertJsonPath('data.sale.slug', $first['sale_slug'])
            ->assertJsonPath('data.sale.user', $this->actor->only(['id', 'name', 'login']));

        $this->api()->getJson('/api/events?filter[sale_id]='.$first['sale_id'])
            ->assertOk()
            ->assertJsonPath('data.0.sale.id', $first['sale_id'])
            ->assertJsonPath('data.0.sale.user', $this->actor->only(['id', 'name', 'login']));

        $this->storeEvent(['opportunity_id' => $first['id'], 'sale_id' => $second['sale_id']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['opportunity_id']);
    }

    public function test_user_cannot_have_overlapping_events(): void
    {
        $id = $this->storeEvent(['end_at' => '2026-10-05 11:00:00'])->assertCreated()->json('data.id');

        foreach ([
            ['start_at' => '2026-10-05 10:30:00'],
            ['start_at' => '2026-10-05 10:00:00'],
            ['start_at' => '2026-10-05 09:30:00', 'end_at' => '2026-10-05 10:15:00'],
            ['start_at' => '2026-10-05 09:00:00', 'end_at' => '2026-10-05 12:00:00'],
        ] as $overlap) {
            $this->storeEvent($overlap)->assertUnprocessable()->assertJsonValidationErrors(['start_at']);
        }

        $this->actor->update(['language' => Language::Spanish]);
        $this->storeEvent()->assertUnprocessable()->assertJsonValidationErrors([
            'start_at' => 'El usuario ya tiene un evento registrado en el periodo seleccionado.',
        ]);
        $this->actor->update(['language' => Language::English]);

        $this->storeEvent(['start_at' => '2026-10-05 11:00:00', 'end_at' => '2026-10-05 12:00:00'])->assertCreated();
        $this->storeEvent(['start_at' => '2026-10-05 09:00:00', 'end_at' => '2026-10-05 10:00:00'])->assertCreated();

        $other = User::factory()->create(['role' => 'admin']);
        $this->storeEvent(['user_id' => $other->id])->assertCreated();

        $this->api()->putJson("/api/event/{$id}", $this->payload([
            'end_at' => '2026-10-05 11:00:00',
            'notes' => 'Same slot',
        ]))->assertOk();

        $this->api()->putJson("/api/event/{$id}", $this->payload([
            'start_at' => '2026-10-05 11:30:00',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['start_at']);
    }

    public function test_cancelled_events_do_not_block_the_period(): void
    {
        $id = $this->storeEvent(['end_at' => '2026-10-05 11:00:00'])->assertCreated()->json('data.id');

        $this->api()->postJson("/api/event/{$id}/status", ['status_id' => $this->statusId('EV_CANCELLED')])->assertOk();

        $this->storeEvent(['end_at' => '2026-10-05 11:00:00'])->assertCreated();
        $this->storeEvent([
            'status_id' => $this->statusId('EV_CANCELLED'),
            'end_at' => '2026-10-05 11:00:00',
            'notes' => 'Client cancelled',
        ])->assertCreated();
    }

    public function test_payload_is_validated(): void
    {
        $this->storeEvent([
            'event_type_id' => 999999,
            'direction' => 'sideways',
            'outcome' => 'maybe',
            'end_at' => '2026-10-05 09:00:00',
            'contact_id' => 999999,
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'contact_id',
            'event_type_id',
            'direction',
            'outcome',
            'end_at',
        ]);

        $this->api()->postJson('/api/event', collect($this->payload())->except('contact_id')->all())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_id']);

        $this->second->delete();

        $this->storeEvent(['contact_id' => $this->second->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_id']);
    }

    public function test_index_filters_and_sorts(): void
    {
        $this->storeEvent(['name' => 'Early', 'start_at' => '2026-10-01 09:00:00'])->assertCreated();
        $this->storeEvent([
            'name' => 'Late',
            'contact_id' => $this->second->id,
            'event_type_id' => $this->typeId('call'),
            'status_id' => $this->statusId('EV_COMPLETED'),
            'outcome' => 'no_answer',
            'start_at' => '2026-10-10 09:00:00',
        ])->assertCreated();

        $this->api()->getJson('/api/events')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Late')
            ->assertJsonPath('data.0.event_type.code', 'call')
            ->assertJsonPath('data.1.name', 'Early')
            ->assertJsonPath('data.1.contact_name', $this->first->name);

        $this->api()->getJson('/api/events?filter[contact_id]='.$this->first->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Early');

        $this->api()->getJson("/api/events?filter[contact_id]={$this->first->id},{$this->second->id}")
            ->assertOk()->assertJsonCount(2, 'data');

        $this->api()->getJson('/api/events?filter[contact_name]='.urlencode($this->second->name))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Late');

        $this->api()->getJson('/api/events?filter[event_type_id]='.$this->typeId('call'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Late');

        $this->api()->getJson('/api/events?filter[status_id]='.$this->statusId('EV_PENDING'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Early');

        $this->api()->getJson('/api/events?filter[outcome]=no_answer')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Late');

        $this->api()->getJson('/api/events?filter[start_at]=2026-10-01,2026-10-05&sort=name')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Early');

        $this->api()->getJson('/api/events?filter[unknown]=1')->assertUnprocessable();
    }

    public function test_destroy_requires_a_reason_and_soft_deletes_the_event(): void
    {
        $id = $this->storeEvent()->json('data.id');

        $this->api()->deleteJson("/api/event/{$id}")->assertUnprocessable()->assertJsonValidationErrors(['reason']);

        $this->api()->deleteJson("/api/event/{$id}", ['reason' => 'Cancelled by client'])->assertOk();

        $this->assertSoftDeleted('events', ['id' => $id, 'deleted_reason' => 'Cancelled by client']);
        $this->assertNull(Event::query()->find($id));
        $this->api()->getJson("/api/event/{$id}")->assertNotFound();
        $this->api()->getJson('/api/contact/'.$this->first->id)->assertOk()->assertJsonCount(0, 'data.events');
    }

    public function test_deleting_the_contact_soft_deletes_its_events(): void
    {
        $id = $this->storeEvent()->json('data.id');

        $this->api()->deleteJson('/api/contact/'.$this->first->id, ['reason' => 'Duplicated'])->assertOk();

        $this->assertSoftDeleted('events', ['id' => $id, 'deleted_reason' => 'Duplicated', 'updated_by' => $this->actor->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function storeEvent(array $overrides = []): TestResponse
    {
        return $this->api()->postJson('/api/event', $this->payload($overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'contact_id' => $this->first->id,
            'name' => 'Kickoff',
            'event_type_id' => $this->typeId('meeting'),
            'status_id' => $this->statusId('EV_PENDING'),
            'start_at' => '2026-10-05 10:00:00',
            'location' => 'Office',
            ...$overrides,
        ];
    }

    private function typeId(string $code): int
    {
        return EventType::query()->where('code', $code)->value('id');
    }

    private function statusId(string $code): int
    {
        return Status::query()->where('code', $code)->value('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function createOpportunity(): array
    {
        return $this->api()->postJson('/api/opportunity', [
            'contact_id' => $this->first->id,
            'name' => 'Deal',
            'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
            'amount' => 1000,
            'user_id' => $this->actor->id,
            'status_id' => $this->statusId('OPP_PROSPECTING'),
        ])->assertCreated()->json('data');
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->actor)->createToken('api')->plainTextToken);
    }
}
