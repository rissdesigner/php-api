<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Enums\StatusLifecycle;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\EventType;
use App\Models\LostReason;
use App\Models\PaymentMethod;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StatusEditLockTest extends TestCase
{
    use RefreshDatabase;

    private const LOCKED = 'The record cannot be modified in its current status.';

    private User $actor;

    private Contact $contact;

    private Currency $mxn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->contact = Contact::factory()->create(['user_id' => $this->actor->id, 'client_at' => null]);
        $this->mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
    }

    public function test_a_cancelled_contact_is_read_only_until_it_is_reopened(): void
    {
        $this->changeStatus("/api/contact/{$this->contact->id}", 'CN_DISQUALIFIED')->assertOk();

        $this->updateContact()->assertUnprocessable()->assertJsonPath('errors.status_id.0', self::LOCKED);
        $this->assertNotSame('Renamed', $this->contact->fresh()->name);

        $this->changeStatus("/api/contact/{$this->contact->id}", 'CN_CONTACTED')->assertOk();
        $this->updateContact()->assertOk()->assertJsonPath('data.name', 'Renamed');
    }

    public function test_a_client_contact_stays_editable_but_a_registered_client_keeps_its_status(): void
    {
        $this->assertSame(StatusLifecycle::Active, Status::query()->where('code', 'CN_CLIENT')->firstOrFail()->status);
        $this->contact->update(['status_id' => $this->statusId('CN_CLIENT'), 'client_at' => now()]);

        $this->updateContact()->assertOk();
        $this->changeStatus("/api/contact/{$this->contact->id}", 'CN_LOST')
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The status of a registered client cannot be changed.');
    }

    public function test_won_or_lost_opportunities_are_read_only_until_they_are_reopened(): void
    {
        $id = $this->createOpportunity();
        $lostReasonId = LostReason::query()->where('slug', 'price')->value('id');

        foreach ([['OPP_WON', []], ['OPP_LOST', ['lost_reason_id' => $lostReasonId]]] as [$code, $extra]) {
            $this->changeStatus("/api/opportunity/{$id}", $code, $extra)->assertOk();
            $this->updateOpportunity($id)->assertUnprocessable()->assertJsonPath('errors.status_id.0', self::LOCKED);
        }

        $this->changeStatus("/api/opportunity/{$id}", 'OPP_NEGOTIATION')->assertOk();
        $this->updateOpportunity($id)->assertOk()->assertJsonPath('data.name', 'Renamed deal');
    }

    public function test_applied_or_cancelled_payments_are_read_only_until_they_are_reopened(): void
    {
        $id = $this->api()->postJson('/api/payment', $this->paymentPayload('PAY_APPLIED'))->assertCreated()->json('data.id');

        $this->updatePayment($id, 'PAY_APPLIED')->assertUnprocessable()->assertJsonPath('errors.status_id.0', self::LOCKED);

        $this->changeStatus("/api/payment/{$id}", 'PAY_CANCEL')->assertOk();
        $this->updatePayment($id, 'PAY_DRAFT')->assertUnprocessable()->assertJsonPath('errors.status_id.0', self::LOCKED);

        $this->changeStatus("/api/payment/{$id}", 'PAY_DRAFT')->assertOk();
        $this->updatePayment($id, 'PAY_DRAFT')->assertOk()->assertJsonPath('data.amount', '250.00');
    }

    public function test_cancelled_events_are_read_only_until_reopened_and_completed_events_stay_locked(): void
    {
        $id = $this->api()->postJson('/api/event', $this->eventPayload('EV_PENDING'))->assertCreated()->json('data.id');

        $this->changeStatus("/api/event/{$id}", 'EV_CANCELLED')->assertOk();
        $this->updateEvent($id)->assertUnprocessable()->assertJsonPath('errors.status_id.0', self::LOCKED);

        $this->changeStatus("/api/event/{$id}", 'EV_RESCHEDULED')->assertOk();
        $this->updateEvent($id)->assertOk()->assertJsonPath('data.name', 'Follow-up');

        $this->changeStatus("/api/event/{$id}", 'EV_COMPLETED')->assertOk();
        $this->updateEvent($id)->assertUnprocessable()->assertJsonPath('errors.status_id.0', self::LOCKED);
        $this->changeStatus("/api/event/{$id}", 'EV_RESCHEDULED')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status_id');
    }

    public function test_lists_and_details_expose_the_lock_flags_of_contacts_payments_and_events(): void
    {
        $this->contact->update(['status_id' => $this->statusId('CN_CLIENT'), 'client_at' => now()]);
        $paymentId = $this->api()->postJson('/api/payment', $this->paymentPayload('PAY_APPLIED'))->assertCreated()->json('data.id');
        $eventId = $this->api()->postJson('/api/event', $this->eventPayload('EV_COMPLETED'))->assertCreated()->json('data.id');

        $this->assertLockFlags("/api/contacts?filter[id]={$this->contact->id}", "/api/contact/{$this->contact->id}", [true, false, true]);
        $this->assertLockFlags("/api/payments?filter[id]={$paymentId}", "/api/payment/{$paymentId}", [false, true, true]);
        $this->assertLockFlags("/api/events?filter[id]={$eventId}", "/api/event/{$eventId}", [false, false, true]);

        $this->createOpportunity();
        $this->contact->update(['status_id' => $this->statusId('CN_DISQUALIFIED')]);

        $this->assertLockFlags("/api/contacts?filter[id]={$this->contact->id}", "/api/contact/{$this->contact->id}", [false, true, false]);
    }

    /**
     * @param  array{bool, bool, bool}  $flags  can_edit, can_change_status, can_delete
     */
    private function assertLockFlags(string $listUrl, string $detailUrl, array $flags): void
    {
        [$edit, $status, $delete] = $flags;

        $this->api()->getJson($listUrl)
            ->assertOk()
            ->assertJsonPath('data.0.can_edit', $edit)
            ->assertJsonPath('data.0.can_change_status', $status)
            ->assertJsonPath('data.0.can_delete', $delete);
        $this->api()->getJson($detailUrl)
            ->assertOk()
            ->assertJsonPath('data.can_edit', $edit)
            ->assertJsonPath('data.can_change_status', $status)
            ->assertJsonPath('data.can_delete', $delete);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function changeStatus(string $url, string $code, array $extra = []): TestResponse
    {
        return $this->api()->postJson("{$url}/status", ['status_id' => $this->statusId($code), ...$extra]);
    }

    private function updateContact(): TestResponse
    {
        return $this->api()->putJson("/api/contact/{$this->contact->id}", ['name' => 'Renamed']);
    }

    private function createOpportunity(): int
    {
        return $this->api()->postJson('/api/opportunity', [
            'contact_id' => $this->contact->id,
            'name' => 'Enterprise deal',
            'currency_id' => $this->mxn->id,
            'amount' => 1000,
            'user_id' => $this->actor->id,
            'status_id' => $this->statusId('OPP_PROSPECTING'),
        ])->assertCreated()->json('data.id');
    }

    private function updateOpportunity(int $id): TestResponse
    {
        return $this->api()->putJson("/api/opportunity/{$id}", [
            'name' => 'Renamed deal',
            'currency_id' => $this->mxn->id,
            'amount' => 2500,
            'user_id' => $this->actor->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentPayload(string $status, int $amount = 100): array
    {
        return [
            'contact_id' => $this->contact->id,
            'status_id' => $this->statusId($status),
            'payment_date' => now()->toDateString(),
            'amount' => $amount,
            'currency_id' => $this->mxn->id,
            'payment_method_id' => PaymentMethod::query()->where('slug', 'transfer')->value('id'),
        ];
    }

    private function updatePayment(int $id, string $status): TestResponse
    {
        return $this->api()->putJson("/api/payment/{$id}", $this->paymentPayload($status, amount: 250));
    }

    /**
     * @return array<string, mixed>
     */
    private function eventPayload(string $status, string $name = 'Kickoff'): array
    {
        return [
            'contact_id' => $this->contact->id,
            'name' => $name,
            'event_type_id' => EventType::query()->where('code', 'meeting')->value('id'),
            'status_id' => $this->statusId($status),
            'start_at' => '2026-10-05 10:00:00',
        ];
    }

    private function updateEvent(int $id): TestResponse
    {
        return $this->api()->putJson("/api/event/{$id}", $this->eventPayload('EV_RESCHEDULED', name: 'Follow-up'));
    }

    private function statusId(string $code): int
    {
        return Status::query()->where('code', $code)->value('id');
    }

    private function api(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->actor->createToken('api')->plainTextToken);
    }
}
