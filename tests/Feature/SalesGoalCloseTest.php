<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\SalesGoalPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsSalesGoalRecords;
use Tests\TestCase;

class SalesGoalCloseTest extends TestCase
{
    use BuildsSalesGoalRecords, RefreshDatabase;

    private User $admin;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-15 12:00:00'));
        $this->admin = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->seller = User::factory()->create(['role' => 'user', 'language' => Language::English]);
    }

    public function test_routes_require_authentication(): void
    {
        $this->postJson('/api/sales-goal/close', [])->assertUnauthorized();
        $this->getJson('/api/sales-goal-payments')->assertUnauthorized();
        $this->getJson('/api/sales-goal-payment/1')->assertUnauthorized();
        $this->deleteJson('/api/sales-goal-payment/1')->assertUnauthorized();
    }

    public function test_closing_stores_the_statement_and_the_applied_records(): void
    {
        $this->createGoal(
            $this->seller,
            '2026-10',
            ['opportunities' => [2, 50], 'paid_invoices' => [1160, 50]],
            ['commission_percent' => 10]
        );
        $opportunity = $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $invoice = $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');

        $response = $this->close('2026-10')
            ->assertCreated()
            ->assertJsonPath('data.slug', 'SGP-2026-000001')
            ->assertJsonPath('data.user.id', $this->seller->id)
            ->assertJsonPath('data.period', '2026-10')
            ->assertJsonPath('data.score', '75.00')
            ->assertJsonPath('data.threshold_percent', '50.00')
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.bonus_base', '1000.00')
            ->assertJsonPath('data.bonus_amount', '750.00')
            ->assertJsonPath('data.commission_amount', '100.00')
            ->assertJsonPath('data.total_amount', '850.00')
            ->assertJsonPath('data.metrics.0.metric', 'opportunities')
            ->assertJsonPath('data.created_by_user.id', $this->admin->id);

        $items = collect($response->json('data.items'))->keyBy('metric');
        $this->assertSame($opportunity->id, $items['opportunities']['item_id']);
        $this->assertSame($opportunity->slug, $items['opportunities']['record']['slug']);
        $this->assertSame($opportunity->contact_id, $items['contacts']['item_id']);
        $this->assertSame($invoice->slug, $items['paid_invoices']['record']['slug']);
        $this->assertSame('1160.00', $items['paid_invoices']['amount']);
        $this->assertSame('100.00', $items['paid_invoices']['commission_amount']);

        $this->api()->getJson('/api/sales-goal-payment/'.$response->json('data.id'))
            ->assertOk()
            ->assertJsonCount(3, 'data.items');
    }

    public function test_next_period_skips_applied_records_and_picks_up_pending_ones(): void
    {
        $this->createGoal($this->seller, '2026-09', ['opportunities' => [2, 100]]);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-05 10:00:00');
        $late = $this->createOpportunity($this->seller, 'OPP_PROSPECTING', '2026-09-20 10:00:00');

        $this->close('2026-09')->assertCreated()->assertJsonPath('data.score', '50.00');

        $late->update(['status_id' => $this->statusId('OPP_PROPOSAL')]);

        $this->api()->getJson("/api/sales-goals/summary?period=2026-10&user_id={$this->seller->id}")
            ->assertOk()
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '1');
        $items = collect($this->close('2026-10')->assertCreated()->json('data.items'))
            ->where('metric', 'opportunities');
        $this->assertSame([$late->id], $items->pluck('item_id')->all());
    }

    public function test_closing_below_the_threshold_still_applies_the_records(): void
    {
        $this->createGoal($this->seller, '2026-09', ['opportunities' => [4, 100]], ['commission_percent' => 10]);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [4, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-05 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-09-10 00:00:00');

        $this->close('2026-09')
            ->assertCreated()
            ->assertJsonPath('data.score', '25.00')
            ->assertJsonPath('data.eligible', false)
            ->assertJsonPath('data.bonus_amount', '0.00')
            ->assertJsonPath('data.commission_amount', '100.00');

        $this->api()->getJson("/api/sales-goals/summary?period=2026-10&user_id={$this->seller->id}")
            ->assertOk()
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '0')
            ->assertJsonPath('data.sellers.0.commission_amount', '0.00');
    }

    public function test_closing_uses_the_goal_in_force_for_the_period(): void
    {
        $goal = $this->createGoal($this->seller, '2026-08', ['opportunities' => [1, 100]], ['effective_to' => '2026-09-01']);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-05 10:00:00');

        $this->close('2026-09')
            ->assertCreated()
            ->assertJsonPath('data.period', '2026-09')
            ->assertJsonPath('data.sales_goal_id', $goal->id)
            ->assertJsonPath('data.score', '100.00');
        $this->close('2026-10')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'There is no goal for this user and period.');
    }

    public function test_closing_is_validated(): void
    {
        $this->createGoal($this->seller, '2026-09', ['opportunities' => [1, 100]]);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [1, 100]]);
        $this->createGoal($this->seller, '2026-11', ['opportunities' => [1, 100]]);

        $this->api()->postJson('/api/sales-goal/close', ['period' => '10/2026'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'period']);
        $this->close('2026-11')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'A future period cannot be closed.');
        $this->close('2026-08')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'There is no goal for this user and period.');

        $this->close('2026-10')->assertCreated();

        $this->close('2026-10')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'The period is already closed.');
        $this->close('2026-09')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'The period must be later than the last closed period of the user.');
    }

    public function test_only_the_latest_closing_can_be_deleted_and_then_regenerated(): void
    {
        $this->createGoal($this->seller, '2026-09', ['opportunities' => [1, 100]]);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [1, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-05 10:00:00');
        $september = $this->close('2026-09')->assertCreated()->json('data.id');
        $october = $this->close('2026-10')->assertCreated()->json('data.id');

        $this->api()->deleteJson("/api/sales-goal-payment/{$september}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'Only the latest closing of the user can be deleted.');

        $this->api()->deleteJson("/api/sales-goal-payment/{$october}")
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');
        $this->assertDatabaseMissing('sales_goal_payments', ['id' => $october]);
        $this->assertDatabaseMissing('sales_goal_payment_items', ['sales_goal_payment_id' => $october]);

        $this->close('2026-10')->assertCreated()->assertJsonPath('data.score', '100.00');
    }

    public function test_statements_of_other_sellers_require_the_view_all_permission(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [1, 100]]);
        $other = User::factory()->create(['role' => 'user']);
        $this->createGoal($other, '2026-10', ['opportunities' => [1, 100]]);
        $own = $this->close('2026-10')->json('data.id');
        $foreign = $this->close('2026-10', $other)->json('data.id');

        $this->api($this->seller)->postJson('/api/sales-goal/close', [])->assertForbidden();
        $this->grantPermission($this->seller, 'SALES_GOALS_SUMMARY');

        $response = $this->api($this->seller)->getJson('/api/sales-goal-payments')->assertOk();
        $this->assertSame([$own], array_column($response->json('data'), 'id'));
        $this->api($this->seller)->getJson("/api/sales-goal-payment/{$own}")->assertOk();
        $this->api($this->seller)->getJson("/api/sales-goal-payment/{$foreign}")->assertForbidden();

        $this->grantPermission($this->seller, 'SALES_GOALS_VIEW_ALL');

        $this->api($this->seller)->getJson("/api/sales-goal-payment/{$foreign}")->assertOk();
        $response = $this->api($this->seller)->getJson("/api/sales-goal-payments?filter[user_id]={$other->id}")->assertOk();
        $this->assertSame([$foreign], array_column($response->json('data'), 'id'));
        $this->assertSame(2, SalesGoalPayment::query()->count());
    }

    private function close(string $period, ?User $seller = null): TestResponse
    {
        return $this->api()->postJson('/api/sales-goal/close', [
            'user_id' => ($seller ?? $this->seller)->id,
            'period' => $period,
        ]);
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
