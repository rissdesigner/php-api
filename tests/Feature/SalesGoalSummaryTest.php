<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsSalesGoalRecords;
use Tests\TestCase;

class SalesGoalSummaryTest extends TestCase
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

    public function test_only_active_or_completed_records_count(): void
    {
        $this->createGoal($this->seller, '2026-10', [
            'contacts' => [2, 10],
            'events' => [2, 10],
            'opportunities' => [2, 20],
            'quotes' => [2, 10],
            'paid_invoices' => [1160, 50],
        ]);

        $this->createOpportunity($this->seller, 'OPP_INITIAL_CONTACT', '2026-10-02 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_PROSPECTING', '2026-10-02 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_LOST', '2026-10-02 10:00:00');
        $this->createQuote($this->seller, 'QT_SENT', '2026-10-03 10:00:00');
        $this->createQuote($this->seller, 'QT_DRAFT', '2026-10-03 10:00:00');
        $this->createQuote($this->seller, 'QT_REJECTED', '2026-10-03 10:00:00');
        $this->createEvent($this->seller, 'EV_COMPLETED', '2026-10-04 10:00:00');
        $this->createEvent($this->seller, 'EV_PENDING', '2026-10-04 10:00:00');
        $this->createEvent($this->seller, 'EV_CANCELLED', '2026-10-04 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        $this->createInvoice($this->seller, 'INV_ISSUED', null);

        $this->summary(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.period', '2026-10')
            ->assertJsonCount(1, 'data.sellers')
            ->assertJsonPath('data.sellers.0.user.id', $this->seller->id)
            ->assertJsonPath('data.sellers.0.state', 'open')
            ->assertJsonPath('data.sellers.0.metrics.0.metric', 'contacts')
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '1')
            ->assertJsonPath('data.sellers.0.metrics.1.actual', '1')
            ->assertJsonPath('data.sellers.0.metrics.2.actual', '1')
            ->assertJsonPath('data.sellers.0.metrics.2.contribution', '10.00')
            ->assertJsonPath('data.sellers.0.metrics.3.actual', '1')
            ->assertJsonPath('data.sellers.0.metrics.4.actual', '1160.00')
            ->assertJsonPath('data.sellers.0.metrics.4.progress', '100.00')
            ->assertJsonPath('data.sellers.0.score', '75.00')
            ->assertJsonPath('data.sellers.0.eligible', true)
            ->assertJsonPath('data.sellers.0.bonus_amount', '750.00')
            ->assertJsonPath('data.sellers.0.total_amount', '750.00');
    }

    public function test_progress_is_capped_except_for_paid_invoices(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [1, 50], 'paid_invoices' => [1000, 50]]);

        foreach (range(1, 3) as $ignored) {
            $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        }

        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-06 00:00:00');

        $this->summary(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.sellers.0.metrics.0.progress', '300.00')
            ->assertJsonPath('data.sellers.0.metrics.0.capped_progress', '150.00')
            ->assertJsonPath('data.sellers.0.metrics.1.capped_progress', '232.00')
            ->assertJsonPath('data.sellers.0.score', '191.00')
            ->assertJsonPath('data.sellers.0.bonus_amount', '1910.00');
    }

    public function test_bonus_requires_exceeding_the_threshold_but_commission_does_not(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 100]], ['commission_percent' => 10]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');

        $this->summary(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.sellers.0.score', '50.00')
            ->assertJsonPath('data.sellers.0.eligible', false)
            ->assertJsonPath('data.sellers.0.bonus_amount', '0.00')
            ->assertJsonPath('data.sellers.0.commission_amount', '100.00')
            ->assertJsonPath('data.sellers.0.total_amount', '100.00');
    }

    public function test_foreign_currency_invoices_are_converted_to_mxn(): void
    {
        $this->createGoal($this->seller, '2026-10', ['paid_invoices' => [4060, 100]], ['commission_percent' => 5]);
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00', '116.00', '16.00', 'USD');

        $this->summary(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '2030.00')
            ->assertJsonPath('data.sellers.0.score', '50.00')
            ->assertJsonPath('data.sellers.0.commission_amount', '87.50');
    }

    public function test_period_defaults_to_the_current_month_and_includes_pending_records(): void
    {
        $this->createGoal($this->seller, '2026-09', ['opportunities' => [10, 100]]);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [10, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-08-20 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-10 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-10 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-11-01 10:00:00');

        $this->summary(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.period', '2026-10')
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '2');

        $this->summary(['user_id' => $this->seller->id, 'period' => '2026-09'])
            ->assertOk()
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '1');
    }

    public function test_contacts_count_once_by_their_first_countable_opportunity(): void
    {
        $this->createGoal($this->seller, '2026-09', ['contacts' => [10, 100]]);
        $this->createGoal($this->seller, '2026-10', ['contacts' => [10, 100]]);
        $first = $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-10 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_NEGOTIATION', '2026-10-10 10:00:00', $first->contact);
        $this->createOpportunity($this->seller, 'OPP_PROSPECTING', '2026-10-10 10:00:00');

        $this->summary(['user_id' => $this->seller->id, 'period' => '2026-09'])
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '1');
        $this->summary(['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '1');
    }

    public function test_quotes_and_invoices_count_for_the_deal_owner(): void
    {
        $this->createGoal($this->seller, '2026-10', ['quotes' => [1, 50], 'paid_invoices' => [1160, 50]]);
        $quote = $this->createQuote($this->admin, 'QT_SENT', '2026-10-03 10:00:00');
        $invoice = $this->createInvoice($this->admin, 'INV_PAID', '2026-10-05 00:00:00');
        $quote->sale->update(['user_id' => $this->seller->id]);
        $invoice->sale->update(['user_id' => $this->seller->id]);

        $this->summary(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.sellers.0.score', '100.00');
    }

    public function test_sellers_only_see_their_own_summary_without_the_view_all_permission(): void
    {
        $other = User::factory()->create(['role' => 'user']);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [1, 100]], ['bonus_amount' => 500]);
        $this->createGoal($other, '2026-10', ['opportunities' => [2, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createOpportunity($other, 'OPP_PROPOSAL', '2026-10-02 10:00:00');

        $this->summary([], $this->seller)->assertForbidden();
        $this->grantPermission($this->seller, 'SALES_GOALS_SUMMARY');

        $this->summary([], $this->seller)
            ->assertOk()
            ->assertJsonCount(1, 'data.sellers')
            ->assertJsonPath('data.sellers.0.user.id', $this->seller->id);
        $this->summary(['user_id' => $other->id], $this->seller)->assertForbidden();

        $this->summary([])
            ->assertOk()
            ->assertJsonCount(2, 'data.sellers')
            ->assertJsonPath('data.totals.sellers', 2)
            ->assertJsonPath('data.totals.eligible', 1)
            ->assertJsonPath('data.totals.average_score', '75.00')
            ->assertJsonPath('data.totals.bonus_amount', '500.00')
            ->assertJsonPath('data.totals.total_amount', '500.00');
    }

    public function test_closed_period_returns_the_stored_statement(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->api()->postJson('/api/sales-goal/close', ['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertCreated();

        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-03 10:00:00');

        $this->summary(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.sellers.0.state', 'closed')
            ->assertJsonPath('data.sellers.0.sales_goal_payment_slug', 'SGP-2026-000001')
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '1')
            ->assertJsonPath('data.sellers.0.score', '50.00');
    }

    public function test_goal_applies_until_a_newer_goal_starts_or_its_end_month(): void
    {
        $august = $this->createGoal($this->seller, '2026-08', ['opportunities' => [1, 100]]);
        $october = $this->createGoal($this->seller, '2026-10', ['opportunities' => [4, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-10 10:00:00');

        $this->summary(['user_id' => $this->seller->id, 'period' => '2026-09'])
            ->assertJsonPath('data.sellers.0.sales_goal_id', $august->id)
            ->assertJsonPath('data.sellers.0.score', '100.00');
        $this->summary(['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertJsonPath('data.sellers.0.sales_goal_id', $october->id)
            ->assertJsonPath('data.sellers.0.score', '25.00');
        $this->summary(['user_id' => $this->seller->id, 'period' => '2026-07'])->assertJsonCount(0, 'data.sellers');

        $august->update(['effective_to' => '2026-08-01']);

        $this->summary(['user_id' => $this->seller->id, 'period' => '2026-09'])->assertJsonCount(0, 'data.sellers');
        $this->summary(['period' => '2026-08'])->assertJsonPath('data.sellers.0.sales_goal_id', $august->id);
    }

    public function test_query_is_validated(): void
    {
        $this->summary(['period' => '2026-13'])->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->summary(['user_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors('user_id');
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function summary(array $query, ?User $user = null): TestResponse
    {
        return $this->api($user)->getJson('/api/sales-goals/summary?'.http_build_query($query));
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
