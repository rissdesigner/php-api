<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\SalesGoalPayment;
use App\Models\SalesGoalPaymentMetric;
use App\Models\SalesGoalPaymentUser;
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

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-15 12:00:00'));
        $this->admin = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->seller = User::factory()->create(['role' => 'user', 'language' => Language::English]);
        $this->other = User::factory()->create(['role' => 'user', 'language' => Language::English]);
    }

    public function test_routes_require_authentication(): void
    {
        $this->postJson('/api/sales-goal/close', [])->assertUnauthorized();
        $this->getJson('/api/sales-goal-payments')->assertUnauthorized();
        $this->getJson('/api/sales-goal-payment/1')->assertUnauthorized();
        $this->deleteJson('/api/sales-goal-payment/1')->assertUnauthorized();
    }

    public function test_closing_stores_the_statement_of_every_seller_and_marks_the_applied_records(): void
    {
        $this->createGoal(
            $this->seller,
            '2026-10',
            ['opportunities' => [2, 50], 'paid_invoices' => [1160, 50]],
            ['commission_percent' => 10]
        );
        $this->createGoal($this->other, '2026-10', ['opportunities' => [2, 100]]);
        $opportunity = $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $invoice = $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        Invoice::query()->whereKey($invoice->id)->update(['invoice_date' => '2026-10-05']);

        $response = $this->close('2026-10')
            ->assertCreated()
            ->assertJsonPath('data.slug', 'SGP-2026-000001')
            ->assertJsonPath('data.period', '2026-10')
            ->assertJsonPath('data.users_count', 2)
            ->assertJsonPath('data.bonus_amount', '750.00')
            ->assertJsonPath('data.commission_amount', '100.00')
            ->assertJsonPath('data.total_amount', '850.00')
            ->assertJsonPath('data.created_by_user.id', $this->admin->id)
            ->assertJsonPath('data.users.0.user.id', $this->seller->id)
            ->assertJsonPath('data.users.0.score', '75.00')
            ->assertJsonPath('data.users.0.eligible', true)
            ->assertJsonPath('data.users.0.bonus_amount', '750.00')
            ->assertJsonPath('data.users.0.commission_base', '1000.00')
            ->assertJsonPath('data.users.0.commission_amount', '100.00')
            ->assertJsonPath('data.users.0.total_amount', '850.00')
            ->assertJsonPath('data.users.0.invoiced_amount', '1160.00')
            ->assertJsonPath('data.users.0.paid_amount', '0.00')
            ->assertJsonPath('data.users.0.metrics.0.metric', 'opportunities')
            ->assertJsonPath('data.users.0.metrics.0.actual', '1')
            ->assertJsonPath('data.users.0.metrics.1.actual', '1160.00')
            ->assertJsonCount(5, 'data.users.0.detail')
            ->assertJsonPath('data.users.1.user.id', $this->other->id)
            ->assertJsonPath('data.users.1.eligible', false)
            ->assertJsonPath('data.users.1.total_amount', '0.00');

        $id = $response->json('data.id');
        $detail = collect($response->json('data.users.0.detail'))->keyBy('metric');
        $this->assertSame(1, $detail['contacts']['records']);
        $this->assertSame(0, $detail['quotes']['records']);
        $this->assertNull($detail['quotes']['weight']);
        $this->assertSame($id, $opportunity->fresh()->sales_goal_payment_id);
        $this->assertSame($id, $opportunity->contact->fresh()->sales_goal_payment_id);
        $this->assertSame($id, $invoice->fresh()->sales_goal_payment_id);

        $this->api()->getJson("/api/sales-goal-payment/{$id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.users')
            ->assertJsonPath('data.users.0.metrics', $response->json('data.users.0.metrics'));
    }

    public function test_statements_are_shaped_like_the_summary_and_link_to_the_applied_records(): void
    {
        $goal = $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 50], 'paid_invoices' => [1160, 50]]);
        $this->createGoal($this->other, '2026-10', ['opportunities' => [2, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createOpportunity($this->other, 'OPP_PROPOSAL', '2026-10-03 10:00:00');
        $this->createOpportunity($this->other, 'OPP_PROPOSAL', '2026-10-04 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        $id = $this->close('2026-10')->assertCreated()->json('data.id');
        // Pending for the next closing, so the listing must leave it out.
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-06 10:00:00');

        $users = $this->api()->getJson("/api/sales-goal-payment/{$id}")
            ->assertOk()
            ->assertJsonPath('data.users.0.sales_goal_slug', $goal->slug)
            ->assertJsonPath('data.users.0.sales_goal_payment_id', $id)
            ->assertJsonPath('data.users.0.state', 'closed')
            ->assertJsonPath('data.users.0.formula.total', 'Total to pay: 750.00 + 0.00 = 750.00')
            ->assertJsonPath('data.users.0.metrics.0.records', 1)
            ->assertJsonPath('data.users.0.metrics.0.list_filter.sales_goal_payment', "{$id}:{$this->seller->id}")
            ->assertJsonPath('data.users.1.metrics.0.records', 2)
            ->json('data.users');

        foreach ($users as $user) {
            foreach ($user['metrics'] as $metric) {
                $listing = $metric['metric'] === 'paid_invoices' ? 'invoices' : $metric['metric'];

                $this->api()->getJson("/api/{$listing}?".http_build_query(['filter' => $metric['list_filter']]))
                    ->assertOk()
                    ->assertJsonPath('meta.total', $metric['records']);
            }
        }
    }

    public function test_sales_goal_payment_list_filter_is_validated(): void
    {
        $this->api()->getJson('/api/opportunities?filter[sales_goal_payment]=1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.sales_goal_payment');
        $this->api()->getJson('/api/invoices?filter[sales_goal_payment]=1:2026-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.sales_goal_payment');
    }

    public function test_next_period_skips_applied_records_and_picks_up_pending_ones(): void
    {
        $this->createGoal($this->seller, '2026-09', ['opportunities' => [2, 100]]);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-05 10:00:00');
        $late = $this->createOpportunity($this->seller, 'OPP_PROSPECTING', '2026-09-20 10:00:00');

        $this->close('2026-09')->assertCreated()->assertJsonPath('data.users.0.score', '50.00');

        $late->update(['status_id' => $this->statusId('OPP_PROPOSAL')]);

        $this->api()->getJson("/api/sales-goals/summary?period=2026-10&user_id={$this->seller->id}")
            ->assertOk()
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '1');
        $october = $this->close('2026-10')
            ->assertCreated()
            ->assertJsonPath('data.users.0.metrics.0.actual', '1')
            ->json('data.id');
        $this->assertSame($october, $late->fresh()->sales_goal_payment_id);
    }

    public function test_closing_below_the_threshold_still_applies_the_records(): void
    {
        $this->createGoal($this->seller, '2026-09', ['opportunities' => [4, 100]], ['commission_percent' => 10]);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [4, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-05 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-09-10 00:00:00');

        $this->close('2026-09')
            ->assertCreated()
            ->assertJsonPath('data.users.0.score', '25.00')
            ->assertJsonPath('data.users.0.eligible', false)
            ->assertJsonPath('data.users.0.bonus_amount', '0.00')
            ->assertJsonPath('data.users.0.commission_amount', '100.00');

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
            ->assertJsonPath('data.users.0.sales_goal_id', $goal->id)
            ->assertJsonPath('data.users.0.score', '100.00');
        $this->close('2026-10')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'There are no goals for this period.');
    }

    public function test_closing_is_validated(): void
    {
        $this->createGoal($this->seller, '2026-09', ['opportunities' => [1, 100]]);

        $this->api()->postJson('/api/sales-goal/close', ['period' => '10/2026'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('period');
        $this->close('2026-11')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'A future period cannot be closed.');
        $this->close('2026-08')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'There are no goals for this period.');

        $this->close('2026-10')->assertCreated();

        $this->close('2026-10')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'The period is already closed.');
        $this->close('2026-09')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'The period must be later than the last closed period.');
        $this->assertSame(1, SalesGoalPayment::query()->count());
    }

    public function test_deleting_the_latest_closing_keeps_its_history_and_releases_its_records(): void
    {
        $this->createGoal($this->seller, '2026-09', ['opportunities' => [1, 100]]);
        $opportunity = $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-05 10:00:00');
        $september = $this->close('2026-09')->assertCreated()->json('data.id');
        $october = $this->close('2026-10')->assertCreated()->json('data.id');
        $opportunity->delete();

        $this->api()->deleteJson("/api/sales-goal-payment/{$september}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'Only the latest closed period can be deleted.');

        $this->api()->deleteJson("/api/sales-goal-payment/{$october}")
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');
        $this->assertSoftDeleted('sales_goal_payments', ['id' => $october]);
        $this->assertSame(2, SalesGoalPaymentUser::query()->count());
        $this->assertSame(10, SalesGoalPaymentMetric::query()->count());
        $this->assertNull(Opportunity::withTrashed()->find($opportunity->id)->sales_goal_payment_id);
        $this->api()->getJson("/api/sales-goal-payment/{$october}")->assertNotFound();
        $this->assertSame([$september], array_column($this->api()->getJson('/api/sales-goal-payments')->json('data'), 'id'));

        $opportunity->restore();

        $this->close('2026-10')
            ->assertCreated()
            ->assertJsonPath('data.slug', 'SGP-2026-000003')
            ->assertJsonPath('data.users.0.score', '100.00');
    }

    public function test_closings_can_be_filtered_and_sorted(): void
    {
        $this->createGoal($this->seller, '2026-08', ['opportunities' => [1, 100]]);
        $august = $this->close('2026-08')->json('data.id');
        $september = $this->close('2026-09')->json('data.id');

        $ids = fn (string $query): array => array_column($this->api()->getJson("/api/sales-goal-payments?{$query}")->assertOk()->json('data'), 'id');

        $this->assertSame([$september, $august], $ids(''));
        $this->assertSame([$august, $september], $ids('sort=period'));
        $this->assertSame([$august], $ids('filter[period]=2026-08'));
        $this->assertSame([$september], $ids('filter[slug]=000002'));
    }

    public function test_closings_have_their_own_permissions(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [1, 100]]);
        $id = $this->close('2026-10')->json('data.id');

        $this->api($this->seller)->postJson('/api/sales-goal/close', ['period' => '2026-10'])->assertForbidden();
        $this->api($this->seller)->getJson('/api/sales-goal-payments')->assertForbidden();

        $this->grantPermission($this->seller, 'GET_SALES_GOAL_PAYMENTS');
        $this->api($this->seller)->getJson('/api/sales-goal-payments')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->api($this->seller)->getJson("/api/sales-goal-payment/{$id}")->assertForbidden();

        $this->grantPermission($this->seller, 'GET_SALES_GOAL_PAYMENT_ID');
        $this->api($this->seller)->getJson("/api/sales-goal-payment/{$id}")->assertOk();
        $this->api($this->seller)->deleteJson("/api/sales-goal-payment/{$id}")->assertForbidden();

        $this->grantPermission($this->seller, 'DELETE_SALES_GOAL_PAYMENT_ID');
        $this->api($this->seller)->deleteJson("/api/sales-goal-payment/{$id}")->assertOk();
    }

    private function close(string $period): TestResponse
    {
        return $this->api()->postJson('/api/sales-goal/close', ['period' => $period]);
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
