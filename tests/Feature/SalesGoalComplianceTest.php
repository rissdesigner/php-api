<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsSalesGoalRecords;
use Tests\TestCase;

class SalesGoalComplianceTest extends TestCase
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

    public function test_open_period_returns_the_score_and_the_records_of_every_metric(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 50], 'paid_invoices' => [2320, 50]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_LOST', '2026-10-02 10:00:00');
        $this->createQuote($this->seller, 'QT_SENT', '2026-10-03 10:00:00');
        $this->createQuote($this->seller, 'QT_SENT', '2026-10-03 10:00:00');
        $this->createEvent($this->seller, 'EV_COMPLETED', '2026-10-04 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        $this->createInvoice($this->seller, 'INV_ISSUED', null);

        $this->compliance(['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.period', '2026-10')
            ->assertJsonPath('data.user.id', $this->seller->id)
            ->assertJsonPath('data.state', 'open')
            ->assertJsonPath('data.score', '50.00')
            ->assertJsonPath('data.metrics.0.actual', '1')
            ->assertJsonPath('data.metrics.1.actual', '1160.00')
            ->assertJsonCount(5, 'data.detail')
            ->assertJsonPath('data.detail.0', [
                'metric' => 'contacts',
                'name' => 'Prospects with opportunity',
                'unit' => 'count',
                'records' => 1,
                'amount' => null,
                'list_filter' => ['sales_goal' => $this->seller->id.':2026-10'],
            ])
            ->assertJsonPath('data.detail.1.records', 1)
            ->assertJsonPath('data.detail.2.records', 1)
            ->assertJsonPath('data.detail.3.records', 2)
            ->assertJsonPath('data.detail.4', [
                'metric' => 'paid_invoices',
                'name' => 'Paid invoices',
                'unit' => 'amount_mxn',
                'records' => 1,
                'amount' => '1160.00',
                'list_filter' => ['sales_goal' => $this->seller->id.':2026-10'],
            ]);
    }

    public function test_closed_period_only_counts_the_records_still_pending(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        $this->api()->postJson('/api/sales-goal/close', ['period' => '2026-10'])
            ->assertCreated();

        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-03 10:00:00');

        $this->compliance(['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertOk()
            ->assertJsonPath('data.state', 'open')
            ->assertJsonPath('data.sales_goal_payment_id', null)
            ->assertJsonPath('data.score', '50.00')
            ->assertJsonPath('data.detail.0.records', 1)
            ->assertJsonPath('data.detail.2.records', 1)
            ->assertJsonPath('data.detail.4.records', 0)
            ->assertJsonPath('data.detail.4.amount', '0.00');
    }

    public function test_list_filter_lists_exactly_the_records_of_every_metric_in_an_open_period(): void
    {
        $other = User::factory()->create(['role' => 'user']);
        $this->createGoal($this->seller, '2026-09', ['opportunities' => [2, 100]]);
        $this->createGoal($other, '2026-09', ['opportunities' => [2, 100]]);

        // Not closed in September, so it is still pending in October.
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-20 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-31 23:30:00');
        $this->createOpportunity($this->seller, 'OPP_LOST', '2026-10-02 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-11-01 00:00:00');
        $this->createOpportunity($other, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createEvent($this->seller, 'EV_COMPLETED', '2026-10-31 18:00:00');
        $this->createEvent($this->seller, 'EV_CANCELLED', '2026-10-04 10:00:00');
        $this->createQuote($this->seller, 'QT_SENT', '2026-10-03 10:00:00');
        $this->createQuote($this->seller, 'QT_DRAFT', '2026-10-03 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-31 00:00:00');
        $this->createInvoice($this->seller, 'INV_ISSUED', null);

        $detail = $this->compliance(['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertOk()
            ->assertJsonPath('data.detail.0.records', 2)
            ->assertJsonPath('data.detail.1.records', 1)
            ->assertJsonPath('data.detail.2.records', 2)
            ->assertJsonPath('data.detail.3.records', 1)
            ->assertJsonPath('data.detail.4.records', 1)
            ->json('data.detail');

        $this->assertListTotalsMatch($detail);
    }

    public function test_list_filter_of_a_closed_period_lists_only_the_pending_records(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 100]]);
        $applied = $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        $this->api()->postJson('/api/sales-goal/close', ['period' => '2026-10'])
            ->assertCreated();

        $pending = $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-03 10:00:00');
        $applied->update(['status_id' => $this->statusId('OPP_PROPOSAL')]);

        $detail = $this->compliance(['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertOk()
            ->assertJsonPath('data.detail.2.records', 1)
            ->json('data.detail');

        $this->assertListTotalsMatch($detail);
        $this->api()->getJson('/api/opportunities?'.http_build_query(['filter' => $detail[2]['list_filter']]))
            ->assertJsonPath('data.0.id', $pending->id);
    }

    public function test_invoice_paid_in_the_period_counts_by_its_payment_date_and_draft_payments_do_not(): void
    {
        $this->createGoal($this->seller, '2026-10', ['paid_invoices' => [1160, 100]]);
        // Both invoices were issued on 2026-09-01.
        $paid = $this->createInvoice($this->seller, 'INV_ISSUED', null);
        $draft = $this->createInvoice($this->seller, 'INV_ISSUED', null);
        $this->pay($paid, 'PAY_APPLIED');
        $this->pay($draft, 'PAY_DRAFT');

        $this->api()->getJson('/api/invoices?filter[paid_at]=2026-10-01,2026-10-31')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $paid->id);
        $this->api()->getJson('/api/invoices?filter[paid_at]=2026-10-01,2026-10-30')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $detail = $this->compliance(['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertOk()
            ->assertJsonPath('data.detail.4.records', 1)
            ->assertJsonPath('data.detail.4.amount', '1160.00')
            ->json('data.detail');

        $this->assertListTotalsMatch($detail);
    }

    public function test_sellers_only_list_their_own_records_with_the_list_filter_of_another_seller(): void
    {
        $other = User::factory()->create(['role' => 'user']);
        $this->createGoal($other, '2026-10', ['opportunities' => [1, 100]]);
        $this->createOpportunity($other, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->grantPermission($this->seller, 'GET_OPPORTUNITIES');

        $this->api()->getJson("/api/opportunities?filter[sales_goal]={$other->id}:2026-10")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->api($this->seller)->getJson("/api/opportunities?filter[sales_goal]={$other->id}:2026-10")
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_sales_goal_list_filter_is_validated(): void
    {
        $this->api()->getJson('/api/contacts?filter[sales_goal]=2026-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.sales_goal');
        $this->api()->getJson("/api/invoices?filter[sales_goal]={$this->seller->id}:2026-13")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.sales_goal');
    }

    public function test_user_without_goal_for_the_period_returns_not_found(): void
    {
        $this->createGoal($this->seller, '2026-11', ['opportunities' => [2, 100]]);

        $this->compliance(['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertNotFound()
            ->assertJsonPath('message', 'There is no goal for this user and period.');
    }

    public function test_compliance_permission_only_shows_the_own_progress(): void
    {
        $other = User::factory()->create(['role' => 'user']);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [1, 100]]);
        $this->createGoal($other, '2026-10', ['opportunities' => [1, 100]]);

        $this->compliance([], $this->seller)->assertForbidden();
        $this->grantPermission($this->seller, 'GET_SALES_GOALS_COMPLIANCE');

        $this->compliance([], $this->seller)->assertOk()->assertJsonPath('data.user.id', $this->seller->id);
        $this->compliance(['user_id' => $this->seller->id], $this->seller)->assertOk();
        $this->compliance(['user_id' => $other->id], $this->seller)->assertForbidden();
    }

    public function test_summary_permission_shows_the_progress_of_any_seller(): void
    {
        $other = User::factory()->create(['role' => 'user']);
        $this->createGoal($other, '2026-10', ['opportunities' => [1, 100]]);
        $this->grantPermission($this->seller, 'SALES_GOALS_SUMMARY');

        $this->compliance(['user_id' => $other->id], $this->seller)->assertOk()->assertJsonPath('data.user.id', $other->id);
    }

    public function test_query_is_validated(): void
    {
        $this->compliance(['user_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->compliance(['user_id' => $this->seller->id, 'period' => '2026-13'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('period');
    }

    /**
     * @param  list<array<string, mixed>>  $detail
     */
    private function assertListTotalsMatch(array $detail): void
    {
        $listings = [
            'contacts' => 'contacts',
            'events' => 'events',
            'opportunities' => 'opportunities',
            'quotes' => 'quotes',
            'paid_invoices' => 'invoices',
        ];

        foreach ($detail as $row) {
            $this->api()->getJson("/api/{$listings[$row['metric']]}?".http_build_query(['filter' => $row['list_filter']]))
                ->assertOk()
                ->assertJsonPath('meta.total', $row['records']);
        }
    }

    private function pay(Invoice $invoice, string $status): void
    {
        $this->api()->postJson('/api/payment', [
            'contact_id' => $invoice->contact_id,
            'invoice_id' => $invoice->id,
            'status_id' => $this->statusId($status),
            'payment_date' => '2026-10-31',
            'amount' => $invoice->total,
            'currency_id' => $invoice->currency_id,
            'payment_method_id' => PaymentMethod::query()->where('slug', 'transfer')->value('id'),
        ])->assertCreated();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function compliance(array $query, ?User $user = null): TestResponse
    {
        return $this->api($user)->getJson('/api/sales-goals/compliance?'.http_build_query($query));
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
