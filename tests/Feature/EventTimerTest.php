<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Contact;
use App\Models\Event;
use App\Models\EventTimeLog;
use App\Models\EventType;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventTimerTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Contact $contact;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfMinute());
        $this->actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->contact = Contact::factory()->create(['user_id' => $this->actor->id]);
    }

    public function test_routes_require_authentication(): void
    {
        $this->getJson('/api/event-timer/active')->assertUnauthorized();
        $this->postJson('/api/event/1/timer/start')->assertUnauthorized();
        $this->postJson('/api/event/1/timer/pause')->assertUnauthorized();
        $this->postJson('/api/event/1/timer/sync')->assertUnauthorized();
        $this->getJson('/api/event/1/time-logs')->assertUnauthorized();
    }

    public function test_timer_routes_follow_event_permissions(): void
    {
        $viewer = User::factory()->create(['role' => 'user']);
        $this->grantPermission($viewer, 'GET_EVENTS');
        $id = $this->createEvent();

        $this->api($viewer)->getJson('/api/event-timer/active')->assertOk()->assertJsonPath('data', null);
        $this->api($viewer)->getJson("/api/event/{$id}/time-logs")->assertOk();
        $this->api($viewer)->postJson("/api/event/{$id}/timer/start")->assertForbidden();

        $this->grantPermission($viewer, 'PUT_EVENT_ID');

        $this->api($viewer)->postJson("/api/event/{$id}/timer/start")->assertOk();
    }

    public function test_pause_and_resume_accumulate_segments(): void
    {
        $id = $this->createEvent();

        $this->api()->postJson("/api/event/{$id}/timer/start")
            ->assertOk()
            ->assertJsonPath('data.event.id', $id)
            ->assertJsonPath('data.running', true)
            ->assertJsonPath('data.elapsed_seconds', 0);

        $this->travel(90)->seconds();

        $this->api()->postJson("/api/event/{$id}/timer/pause")
            ->assertOk()
            ->assertJsonPath('data.running', false)
            ->assertJsonPath('data.elapsed_seconds', 90);

        $this->travel(10)->minutes();
        $this->api()->getJson('/api/event-timer/active')->assertJsonPath('data.elapsed_seconds', 90);

        $this->api()->postJson("/api/event/{$id}/timer/start")->assertJsonPath('data.running', true);
        $this->travel(30)->seconds();

        $this->api()->postJson("/api/event/{$id}/timer/pause")->assertJsonPath('data.elapsed_seconds', 120);

        $this->assertSame(120, Event::query()->findOrFail($id)->duration_seconds);
        $this->api()->getJson("/api/event/{$id}/time-logs")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.seconds', 30)
            ->assertJsonPath('data.0.end_reason', 'paused')
            ->assertJsonPath('data.0.user.id', $this->actor->id)
            ->assertJsonPath('data.1.seconds', 90);
    }

    public function test_sync_saves_the_elapsed_time(): void
    {
        $id = $this->createEvent();
        $this->api()->postJson("/api/event/{$id}/timer/start");

        $this->travel(60)->seconds();
        $this->api()->postJson("/api/event/{$id}/timer/sync")->assertJsonPath('data.elapsed_seconds', 60);
        $this->assertSame(60, Event::query()->findOrFail($id)->duration_seconds);

        $this->travel(60)->seconds();
        $this->api()->postJson("/api/event/{$id}/timer/sync")->assertJsonPath('data.running', true);
        $this->assertSame(120, Event::query()->findOrFail($id)->duration_seconds);
        $this->api()->getJson("/api/event/{$id}")->assertJsonPath('data.timer.running', true)
            ->assertJsonPath('data.timer.elapsed_seconds', 120);
    }

    public function test_starting_another_event_requires_confirmation(): void
    {
        $first = $this->createEvent('First');
        $second = $this->createEvent('Second', '2026-10-05 11:00:00');
        $this->api()->postJson("/api/event/{$first}/timer/start");
        $this->travel(45)->seconds();

        $this->api()->postJson("/api/event/{$second}/timer/start")
            ->assertStatus(409)
            ->assertJsonPath('data.id', $first)
            ->assertJsonPath('data.name', 'First');

        $this->api()->postJson("/api/event/{$second}/timer/start", ['force' => true])
            ->assertOk()
            ->assertJsonPath('data.event.id', $second);

        $log = EventTimeLog::query()->where('event_id', $first)->firstOrFail();
        $this->assertSame('switched', $log->end_reason->value);
        $this->assertSame(45, $log->seconds);
        $this->assertSame(45, Event::query()->findOrFail($first)->duration_seconds);
    }

    public function test_a_stale_timer_keeps_the_last_saved_minute(): void
    {
        $id = $this->createEvent();
        $this->api()->postJson("/api/event/{$id}/timer/start");
        $this->travel(60)->seconds();
        $this->api()->postJson("/api/event/{$id}/timer/sync");

        $this->travel(30)->minutes();

        $this->api()->getJson('/api/event-timer/active')
            ->assertOk()
            ->assertJsonPath('data.event.id', $id)
            ->assertJsonPath('data.running', false)
            ->assertJsonPath('data.elapsed_seconds', 60);

        $this->assertSame('stale', EventTimeLog::query()->firstOrFail()->end_reason->value);

        $this->api()->postJson("/api/event/{$id}/timer/start")->assertJsonPath('data.elapsed_seconds', 60);
        $this->assertSame(2, EventTimeLog::query()->count());
    }

    public function test_logout_pauses_the_timer(): void
    {
        $id = $this->createEvent();
        $this->api()->postJson("/api/event/{$id}/timer/start");
        $this->travel(75)->seconds();

        $this->api()->postJson('/api/logout')->assertOk();

        $log = EventTimeLog::query()->firstOrFail();
        $this->assertSame('logout', $log->end_reason->value);
        $this->assertSame(75, $log->seconds);

        $this->api()->getJson('/api/event-timer/active')
            ->assertJsonPath('data.running', false)
            ->assertJsonPath('data.elapsed_seconds', 75);
    }

    public function test_completing_the_event_closes_every_timer(): void
    {
        $other = User::factory()->create(['role' => 'admin']);
        $id = $this->createEvent();
        $this->api()->postJson("/api/event/{$id}/timer/start");
        $this->travel(20)->seconds();
        $this->api($other)->postJson("/api/event/{$id}/timer/start");
        $this->travel(40)->seconds();

        $this->api()->postJson("/api/event/{$id}/status", ['status_id' => $this->statusId('EV_COMPLETED')])
            ->assertOk()
            ->assertJsonPath('data.duration_seconds', 100);

        $this->assertSame(0, EventTimeLog::query()->whereNull('ended_at')->count());
        $this->assertSame(2, EventTimeLog::query()->where('end_reason', 'completed')->count());
        $this->api()->getJson('/api/event-timer/active')->assertJsonPath('data', null);

        $this->api()->postJson("/api/event/{$id}/timer/start")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['event']);
    }

    private function createEvent(string $name = 'Call', string $startAt = '2026-10-05 10:00:00'): int
    {
        return $this->api()->postJson('/api/event', [
            'contact_id' => $this->contact->id,
            'name' => $name,
            'event_type_id' => EventType::query()->where('code', 'call')->value('id'),
            'status_id' => $this->statusId('EV_PENDING'),
            'start_at' => $startAt,
        ])->assertCreated()->json('data.id');
    }

    private function statusId(string $code): int
    {
        return Status::query()->where('code', $code)->value('id');
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->actor)->createToken('api')->plainTextToken);
    }
}
