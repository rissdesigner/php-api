<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\SalesGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SalesGoalsCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-15 12:00:00'));
        $this->admin = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->seller = User::factory()->create(['role' => 'user', 'language' => Language::English]);
    }

    public function test_routes_require_authentication_and_permission(): void
    {
        $this->getJson('/api/sales-goals')->assertUnauthorized();
        $this->postJson('/api/sales-goal', [])->assertUnauthorized();
        $this->getJson('/api/sales-goals/summary')->assertUnauthorized();

        $this->api($this->seller)->getJson('/api/sales-goals')->assertForbidden();
        $this->api($this->seller)->postJson('/api/sales-goal', $this->payload())->assertForbidden();
    }

    public function test_it_creates_a_goal_with_its_metrics(): void
    {
        $this->store()
            ->assertCreated()
            ->assertJsonPath('data.slug', 'SG-2026-000001')
            ->assertJsonPath('data.user_id', $this->seller->id)
            ->assertJsonPath('data.user.login', $this->seller->login)
            ->assertJsonPath('data.period', '2026-10')
            ->assertJsonPath('data.bonus_amount', '5000.00')
            ->assertJsonPath('data.threshold_percent', '50.00')
            ->assertJsonPath('data.commission_percent', '3.00')
            ->assertJsonCount(2, 'data.metrics')
            ->assertJsonPath('data.metrics.0.metric', 'opportunities')
            ->assertJsonPath('data.metrics.0.target', '10.00')
            ->assertJsonPath('data.metrics.1.metric', 'paid_invoices')
            ->assertJsonPath('data.metrics.1.weight', '70.00')
            ->assertJsonPath('data.created_by', $this->admin->id);
    }

    public function test_payload_is_validated(): void
    {
        $this->api()->postJson('/api/sales-goal', ['period' => '2026-10-01', 'metrics' => [['metric' => 'calls']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'user_id', 'period', 'bonus_amount', 'metrics.0.metric', 'metrics.0.target', 'metrics.0.weight',
            ]);

        $this->store(['metrics' => [
            ['metric' => 'quotes', 'target' => 5, 'weight' => 30],
            ['metric' => 'quotes', 'target' => 5, 'weight' => 70],
        ]])->assertUnprocessable()->assertJsonValidationErrors('metrics.0.metric');

        $this->store(['metrics' => [
            ['metric' => 'quotes', 'target' => 5, 'weight' => 30],
            ['metric' => 'paid_invoices', 'target' => 1000, 'weight' => 60],
        ]])
            ->assertUnprocessable()
            ->assertJsonPath('errors.metrics.0', 'The weights of the metrics must add up to 100.');
    }

    public function test_a_seller_has_one_goal_per_period(): void
    {
        $this->store()->assertCreated();

        $this->store()
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'There is already a goal for this user and period.');
        $this->store(['period' => '2026-11'])->assertCreated()->assertJsonPath('data.slug', 'SG-2026-000002');
    }

    public function test_it_updates_lists_and_deletes_goals(): void
    {
        $id = $this->store()->json('data.id');
        $this->store(['period' => '2026-11']);

        $this->api()->putJson("/api/sales-goal/{$id}", [
            'bonus_amount' => 8000,
            'threshold_percent' => 60,
            'metrics' => [['metric' => 'quotes', 'target' => 4, 'weight' => 100]],
        ])
            ->assertOk()
            ->assertJsonPath('data.period', '2026-10')
            ->assertJsonPath('data.bonus_amount', '8000.00')
            ->assertJsonPath('data.threshold_percent', '60.00')
            ->assertJsonPath('data.commission_percent', '0.00')
            ->assertJsonCount(1, 'data.metrics')
            ->assertJsonPath('data.metrics.0.metric', 'quotes');

        $response = $this->api()->getJson('/api/sales-goals?filter[period]=2026-10')->assertOk();
        $this->assertSame([$id], array_column($response->json('data'), 'id'));
        $response = $this->api()->getJson("/api/sales-goals?filter[user_id]={$this->seller->id}")->assertOk();
        $this->assertSame(['2026-11', '2026-10'], array_column($response->json('data'), 'period'));
        $this->api()->getJson("/api/sales-goal/{$id}")->assertOk()->assertJsonPath('data.id', $id);

        $this->api()->deleteJson("/api/sales-goal/{$id}")->assertOk()->assertJsonPath('message', 'Deleted.');
        $this->assertDatabaseMissing('sales_goals', ['id' => $id]);
        $this->assertDatabaseMissing('sales_goal_metrics', ['sales_goal_id' => $id]);
    }

    public function test_goal_applied_in_a_closing_only_accepts_a_new_end_month(): void
    {
        $id = $this->store(['period' => '2026-09'])->assertCreated()->json('data.id');
        foreach (['2026-09', '2026-10'] as $period) {
            $this->api()->postJson('/api/sales-goal/close', ['period' => $period])
                ->assertCreated()
                ->assertJsonPath('data.users.0.sales_goal_id', $id);
        }

        $this->api()->putJson("/api/sales-goal/{$id}", $this->payload(['bonus_amount' => 9999]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.metrics.0', 'A goal already applied in a closing only accepts a new end month. Create a new goal to change its terms.');
        $this->api()->putJson("/api/sales-goal/{$id}", $this->payload(['effective_to' => '2026-09']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.effective_to.0', 'The end month cannot be before the last period closed with this goal.');
        $this->api()->putJson("/api/sales-goal/{$id}", $this->payload(['effective_to' => '2026-10']))
            ->assertOk()
            ->assertJsonPath('data.effective_to', '2026-10')
            ->assertJsonPath('data.bonus_amount', '5000.00');

        $this->api()->deleteJson("/api/sales-goal/{$id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'A goal already applied in a closing cannot be deleted.');
        $this->store(['period' => '2026-10'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'The goal must start after the last closed period.');
        $this->store(['period' => '2026-11'])->assertCreated();
        $this->assertSame(2, SalesGoal::query()->count());
    }

    public function test_goals_of_sellers_left_out_of_a_closing_cannot_cover_its_period(): void
    {
        $other = User::factory()->create(['role' => 'user']);
        $ended = $this->store(['period' => '2026-08', 'effective_to' => '2026-08'])->assertCreated()->json('data.id');
        $this->store(['user_id' => $other->id, 'period' => '2026-09'])->assertCreated();
        $this->api()->postJson('/api/sales-goal/close', ['period' => '2026-09'])->assertCreated();

        $this->store(['user_id' => $this->seller->id, 'period' => '2026-09'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'The goal must start after the last closed period.');
        $this->api()->putJson("/api/sales-goal/{$ended}", $this->payload(['period' => '2026-08', 'effective_to' => '2026-10']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.effective_to.0', 'The goal cannot be extended over periods that are already closed.');
        $this->api()->putJson("/api/sales-goal/{$ended}", $this->payload(['period' => '2026-08', 'effective_to' => '2026-08']))
            ->assertOk();
    }

    public function test_end_month_cannot_be_before_the_start_month(): void
    {
        $this->store(['effective_to' => '2026-09'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.effective_to.0', 'The end month cannot be before the start month of the goal.');
        $this->store(['effective_to' => '2026-13'])->assertUnprocessable()->assertJsonValidationErrors('effective_to');

        $this->store(['effective_to' => '2026-12'])->assertCreated()->assertJsonPath('data.effective_to', '2026-12');
    }

    public function test_goals_can_be_listed_by_the_month_they_apply_to(): void
    {
        $first = $this->store(['period' => '2026-08'])->json('data.id');
        $second = $this->store(['period' => '2026-10'])->json('data.id');

        $response = $this->api()->getJson('/api/sales-goals?filter[effective_at]=2026-09')->assertOk();
        $this->assertSame([$first], array_column($response->json('data'), 'id'));
        $response = $this->api()->getJson('/api/sales-goals?filter[effective_at]=2027-03')->assertOk();
        $this->assertSame([$second], array_column($response->json('data'), 'id'));
    }

    public function test_list_filters_sorts_and_exposes_the_validity_key(): void
    {
        $other = User::factory()->create(['role' => 'user', 'language' => Language::English]);
        $open = $this->store(['period' => '2026-08'])->json('data.id');
        $closed = $this->store(['period' => '2026-10', 'effective_to' => '2026-12', 'bonus_amount' => 7500])->json('data.id');
        $third = $this->store(['user_id' => $other->id, 'period' => '2026-10', 'effective_to' => '2026-12'])->json('data.id');

        $this->api()->getJson("/api/sales-goal/{$open}")->assertJsonPath('data.validity', '2026-08/');
        $this->api()->getJson("/api/sales-goal/{$closed}")->assertJsonPath('data.validity', '2026-10/2026-12');

        $ids = fn (string $query): array => array_column($this->api()->getJson('/api/sales-goals?'.$query)->assertOk()->json('data'), 'id');

        $this->assertSame([$open, $closed, $third], $ids("filter[user_id]={$this->seller->id},{$other->id}&sort=id"));
        $this->assertSame([$third], $ids("filter[user_id]={$other->id}"));
        $this->assertSame([$closed, $third], $ids('filter[effective_to]=2026-12&sort=id'));
        $this->assertSame([$closed], $ids('filter[bonus_amount]=7500'));
        $this->assertSame([$open, $closed, $third], $ids('filter[created_at]=2026-10-15&sort=id'));
        $this->assertSame([], $ids('filter[created_at]=2026-10-14'));
        $this->assertSame([$open, $closed, $third], $ids('sort=validity'));
        $this->api()->getJson('/api/sales-goals?filter[created_at]=15-10-2026')->assertUnprocessable();
    }

    public function test_messages_follow_the_user_language(): void
    {
        $this->admin->update(['language' => Language::Spanish]);
        $this->store()->assertCreated();

        $this->store()
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'Ya existe una meta para este usuario y periodo.');
    }

    public function test_metric_catalog_lists_rules_and_defaults(): void
    {
        $response = $this->api()->getJson('/api/sales-goal-metrics')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.metric', 'contacts')
            ->assertJsonPath('data.0.name', 'Prospects with opportunity')
            ->assertJsonPath('data.0.type', 'contact')
            ->assertJsonPath('data.0.unit', 'count')
            ->assertJsonPath('data.0.cap_percent', '150.00')
            ->assertJsonPath('data.0.default_target', '10.00')
            ->assertJsonPath('data.4.metric', 'paid_invoices')
            ->assertJsonPath('data.4.type', 'invoice')
            ->assertJsonPath('data.4.unit', 'amount_mxn')
            ->assertJsonPath('data.4.cap_percent', null)
            ->assertJsonPath('data.4.default_target', '100000.00');

        $this->assertStringContainsString('Commission', $response->json('data.4.description'));
        $this->assertEquals(100, array_sum(array_column($response->json('data'), 'default_weight')));
    }

    public function test_metric_catalog_follows_language_and_config(): void
    {
        config(['sales_goals.metrics.quotes.default_target' => 12]);
        $this->seller->update(['language' => Language::Spanish]);

        $this->api($this->seller)->getJson('/api/sales-goal-metrics')->assertForbidden();
        $this->grantPermission($this->seller, 'SALES_GOALS_SUMMARY');

        $response = $this->api($this->seller)->getJson('/api/sales-goal-metrics')
            ->assertOk()
            ->assertJsonPath('data.3.metric', 'quotes')
            ->assertJsonPath('data.3.name', 'Cotizaciones')
            ->assertJsonPath('data.3.default_target', '12.00');

        $this->assertStringStartsWith('Cotizaciones de ventas del vendedor', $response->json('data.3.description'));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function store(array $extra = []): TestResponse
    {
        return $this->api()->postJson('/api/sales-goal', $this->payload($extra));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $extra = []): array
    {
        return array_merge([
            'user_id' => $this->seller->id,
            'period' => '2026-10',
            'bonus_amount' => 5000,
            'commission_percent' => 3,
            'metrics' => [
                ['metric' => 'opportunities', 'target' => 10, 'weight' => 30],
                ['metric' => 'paid_invoices', 'target' => 150000, 'weight' => 70],
            ],
        ], $extra);
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
