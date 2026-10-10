<?php

namespace Tests\Feature;

use App\Enums\Language;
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
            ]);
    }

    public function test_closed_period_returns_the_records_applied_by_the_closing(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createInvoice($this->seller, 'INV_PAID', '2026-10-05 00:00:00');
        $this->api()->postJson('/api/sales-goal/close', ['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertCreated();

        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-03 10:00:00');

        $this->compliance(['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertOk()
            ->assertJsonPath('data.state', 'closed')
            ->assertJsonPath('data.sales_goal_payment_slug', 'SGP-2026-000001')
            ->assertJsonPath('data.score', '50.00')
            ->assertJsonPath('data.detail.2.records', 1)
            ->assertJsonPath('data.detail.3.records', 0)
            ->assertJsonPath('data.detail.4.records', 1)
            ->assertJsonPath('data.detail.4.amount', '1160.00');
    }

    public function test_user_without_goal_for_the_period_returns_not_found(): void
    {
        $this->createGoal($this->seller, '2026-11', ['opportunities' => [2, 100]]);

        $this->compliance(['user_id' => $this->seller->id, 'period' => '2026-10'])
            ->assertNotFound()
            ->assertJsonPath('message', 'There is no goal for this user and period.');
    }

    public function test_sellers_only_see_their_own_compliance_without_the_view_all_permission(): void
    {
        $other = User::factory()->create(['role' => 'user']);
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [1, 100]]);
        $this->createGoal($other, '2026-10', ['opportunities' => [1, 100]]);

        $this->compliance(['user_id' => $this->seller->id], $this->seller)->assertForbidden();
        $this->grantPermission($this->seller, 'SALES_GOALS_SUMMARY');

        $this->compliance(['user_id' => $this->seller->id], $this->seller)->assertOk();
        $this->compliance(['user_id' => $other->id], $this->seller)->assertForbidden();
        $this->compliance(['user_id' => $other->id])->assertOk();
    }

    public function test_query_is_validated(): void
    {
        $this->compliance([])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->compliance(['user_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->compliance(['user_id' => $this->seller->id, 'period' => '2026-13'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('period');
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
