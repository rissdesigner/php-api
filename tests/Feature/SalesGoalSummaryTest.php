<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Opportunity;
use App\Models\SalesGoalPaymentMetric;
use App\Models\SalesGoalPaymentUser;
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
            ->assertJsonPath('data.sellers.0.bonus_amount', '1000.00');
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
            ->assertJsonPath('data.sellers.0.total_amount', '100.00')
            ->assertJsonPath('data.sellers.0.commission_base', '1000.00')
            ->assertJsonPath('data.sellers.0.formula', [
                'bonus' => 'Bonus: 0.00 (score 50.00% does not exceed the threshold 50.00%)',
                'commission' => 'Commission: 1,000.00 × 10.00% = 100.00 (subtotal before tax of the paid invoices)',
                'total' => 'Total to pay: 0.00 + 100.00 = 100.00',
            ]);
    }

    public function test_formula_explains_the_capped_bonus_in_the_summary_open_and_closed_and_in_compliance(): void
    {
        $this->createGoal($this->seller, '2026-10', ['paid_invoices' => [1000, 100]], ['commission_percent' => 1]);
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-06 00:00:00');
        $formula = [
            'bonus' => 'Bonus: 1,000.00 × 100% = 1,000.00 (score 232.00% capped at 100%; threshold 50.00%)',
            'commission' => 'Commission: 2,000.00 × 1.00% = 20.00 (subtotal before tax of the paid invoices)',
            'total' => 'Total to pay: 1,000.00 + 20.00 = 1,020.00',
        ];
        $query = ['user_id' => $this->seller->id, 'period' => '2026-10'];

        foreach (['open', 'closed'] as $state) {
            if ($state === 'closed') {
                $this->api()->postJson('/api/sales-goal/close', ['period' => '2026-10'])->assertCreated();
            }

            $this->summary($query)
                ->assertOk()
                ->assertJsonPath('data.sellers.0.state', $state)
                ->assertJsonPath('data.sellers.0.score', '232.00')
                ->assertJsonPath('data.sellers.0.bonus_amount', '1000.00')
                ->assertJsonPath('data.sellers.0.commission_base', '2000.00')
                ->assertJsonPath('data.sellers.0.formula', $formula);

            if ($state === 'open') {
                $this->api()->getJson('/api/sales-goals/compliance?'.http_build_query($query))
                    ->assertOk()
                    ->assertJsonPath('data.commission_base', '2000.00')
                    ->assertJsonPath('data.formula', $formula);
            }
        }

        $this->api()->getJson('/api/sales-goals/compliance?'.http_build_query($query))
            ->assertOk()
            ->assertJsonPath('data.state', 'open')
            ->assertJsonPath('data.commission_base', '0.00');

        $this->admin->update(['language' => Language::Spanish]);

        $this->summary($query)
            ->assertJsonPath('data.sellers.0.formula.bonus', 'Bono: 1,000.00 × 100% = 1,000.00 (cumplimiento de 232.00% con tope de 100%; umbral 50.00%)')
            ->assertJsonPath('data.sellers.0.formula.total', 'Total por pagar: 1,000.00 + 20.00 = 1,020.00');
    }

    public function test_formula_of_a_closing_made_before_the_bonus_cap_explains_its_stored_bonus(): void
    {
        $this->createGoal($this->seller, '2026-10', ['paid_invoices' => [1000, 100]]);
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-06 00:00:00');
        $this->api()->postJson('/api/sales-goal/close', ['period' => '2026-10'])
            ->assertCreated();
        SalesGoalPaymentUser::query()->update(['bonus_amount' => 2320, 'total_amount' => 2320]);

        $this->summary(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.sellers.0.formula.bonus', 'Bonus: 1,000.00 × 232.00% = 2,320.00 (closed before the bonus was capped at 100%)')
            ->assertJsonPath('data.sellers.0.formula.total', 'Total to pay: 2,320.00 + 0.00 = 2,320.00');
    }

    public function test_formula_says_when_the_commission_is_rounded_invoice_by_invoice(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [1, 100]], ['commission_percent' => 1]);
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00', '1.74', '0.24');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-06 00:00:00', '1.74', '0.24');

        $this->summary(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.sellers.0.commission_base', '3.00')
            ->assertJsonPath('data.sellers.0.commission_amount', '0.04')
            ->assertJsonPath('data.sellers.0.formula.commission', 'Commission: 3.00 × 1.00% ≈ 0.04 (calculated invoice by invoice on the subtotal before tax)');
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

    public function test_summary_permission_shows_every_seller(): void
    {
        $other = User::factory()->create(['role' => 'user']);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [1, 100]], ['bonus_amount' => 500]);
        $this->createGoal($other, '2026-10', ['opportunities' => [2, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createOpportunity($other, 'OPP_PROPOSAL', '2026-10-02 10:00:00');

        $this->summary([], $this->seller)->assertForbidden();
        $this->grantPermission($this->seller, 'SALES_GOALS_SUMMARY');

        $this->summary(['user_id' => $other->id], $this->seller)
            ->assertOk()
            ->assertJsonCount(1, 'data.sellers')
            ->assertJsonPath('data.sellers.0.user.id', $other->id);
        $this->summary([], $this->seller)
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
        $this->api()->postJson('/api/sales-goal/close', ['period' => '2026-10'])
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

    public function test_metric_records_match_compliance_while_open_and_the_closing_listings_once_closed(): void
    {
        $this->createGoal($this->seller, '2026-09', [
            'contacts' => [10, 20],
            'events' => [10, 20],
            'opportunities' => [10, 20],
            'quotes' => [10, 20],
            'paid_invoices' => [10000, 20],
        ]);
        // Not closed in September, so it is still pending in October.
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-20 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_LOST', '2026-10-02 10:00:00');
        $this->createEvent($this->seller, 'EV_COMPLETED', '2026-10-04 10:00:00');
        $this->createQuote($this->seller, 'QT_SENT', '2026-10-03 10:00:00');
        $this->createQuote($this->seller, 'QT_SENT', '2026-10-03 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-06 00:00:00');

        $metrics = $this->assertRecordsMatchCompliance();
        $this->assertSame('2320.00', $metrics['paid_invoices']['actual']);
        $this->assertSame(2, $metrics['paid_invoices']['records']);
        $this->assertSame(2, $metrics['opportunities']['records']);
        $this->api()->getJson('/api/invoices?'.http_build_query(['filter' => $metrics['paid_invoices']['list_filter']]))
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $paymentId = $this->api()->postJson('/api/sales-goal/close', ['period' => '2026-10'])
            ->assertCreated()
            ->json('data.id');
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-07 10:00:00');

        $metrics = collect($this->summary(['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertJsonPath('data.sellers.0.state', 'closed')
            ->json('data.sellers.0.metrics'))
            ->keyBy('metric');
        $this->assertSame(2, $metrics['opportunities']['records']);
        $this->assertSame(2, $metrics['paid_invoices']['records']);
        $listings = ['contacts' => 'contacts', 'events' => 'events', 'opportunities' => 'opportunities', 'quotes' => 'quotes', 'paid_invoices' => 'invoices'];

        foreach ($metrics as $metric => $row) {
            $this->assertSame(['sales_goal_payment' => $paymentId.':'.$this->seller->id], $row['list_filter'], $metric);
            $this->api()->getJson("/api/{$listings[$metric]}?".http_build_query(['filter' => $row['list_filter']]))
                ->assertOk()
                ->assertJsonPath('meta.total', $row['records']);
        }

        $this->api()->getJson('/api/sales-goals/compliance?'.http_build_query(['user_id' => $this->seller->id, 'period' => '2026-10']))
            ->assertJsonPath('data.detail.2.records', 1);
    }

    public function test_closing_stores_every_metric_and_its_records_leave_the_live_calculation(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 100]]);
        $applied = $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $paymentId = $this->api()->postJson('/api/sales-goal/close', ['period' => '2026-10'])->assertCreated()->json('data.id');

        $stored = SalesGoalPaymentMetric::query()->get()->keyBy(fn (SalesGoalPaymentMetric $metric): string => $metric->metric->value);
        $this->assertCount(5, $stored);
        $this->assertSame(1, $stored['opportunities']->records);
        $this->assertNull($stored['quotes']->weight);
        $this->assertNotNull($applied->fresh()->sales_goal_payment_id);

        $this->summary(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.sellers.0.state', 'closed')
            ->assertJsonPath('data.sellers.0.metrics.0.records', 1)
            ->assertJsonPath('data.sellers.0.metrics.0.list_filter', ['sales_goal_payment' => $paymentId.':'.$this->seller->id]);
        $this->summary(['user_id' => $this->seller->id, 'period' => '2026-11'])
            ->assertOk()
            ->assertJsonPath('data.sellers.0.state', 'open')
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '0');

        Opportunity::query()->whereKey($applied->id)->update(['sales_goal_payment_id' => null]);

        $this->summary(['user_id' => $this->seller->id, 'period' => '2026-11'])
            ->assertJsonPath('data.sellers.0.metrics.0.actual', '1');
    }

    public function test_query_is_validated(): void
    {
        $this->summary(['period' => '2026-13'])->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->summary(['user_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors('user_id');
    }

    /**
     * @return array<string, array<string, mixed>> metric => summary metric
     */
    private function assertRecordsMatchCompliance(): array
    {
        $query = ['user_id' => $this->seller->id, 'period' => '2026-10'];
        $metrics = collect($this->summary($query)->assertOk()->assertJsonPath('data.sellers.0.state', 'open')->json('data.sellers.0.metrics'))
            ->keyBy('metric');
        $detail = collect($this->api()->getJson('/api/sales-goals/compliance?'.http_build_query($query))->assertOk()->json('data.detail'))
            ->keyBy('metric');

        $this->assertCount(5, $metrics);

        foreach ($metrics as $metric => $row) {
            $this->assertSame($detail[$metric]['records'], $row['records'], $metric);
            $this->assertSame($detail[$metric]['list_filter'], $row['list_filter'], $metric);
        }

        return $metrics->all();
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
