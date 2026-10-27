<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Enums\StatusType;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsSalesGoalRecords;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use BuildsSalesGoalRecords, RefreshDatabase;

    private User $admin;

    private User $seller;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-15 12:00:00'));
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin', 'language' => Language::English]);
        $this->seller = User::factory()->create(['role' => 'user', 'name' => 'Seller', 'language' => Language::English]);
        $this->other = User::factory()->create(['role' => 'user', 'name' => 'Other', 'language' => Language::English]);
        $this->grantPermission($this->seller, 'DASHBOARD_VIEW');
    }

    public function test_admin_gets_the_whole_team_or_the_chosen_user(): void
    {
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createOpportunity($this->other, 'OPP_PROPOSAL', '2026-10-03 10:00:00');
        $this->createOpportunity($this->other, 'OPP_PROPOSAL', '2026-09-30 23:59:59');

        $this->dashboard('summary')
            ->assertOk()
            ->assertJsonPath('data.opportunities', 2)
            ->assertJsonPath('data.currency', 'MXN');
        $this->dashboard('summary', ['user_id' => $this->seller->id])
            ->assertOk()
            ->assertJsonPath('data.opportunities', 1);
    }

    public function test_non_admin_always_gets_their_own_data(): void
    {
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createOpportunity($this->other, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createOpportunity($this->other, 'OPP_PROPOSAL', '2026-10-02 10:00:00');

        $this->dashboard('summary', ['user_id' => $this->other->id], $this->seller)
            ->assertOk()
            ->assertJsonPath('data.opportunities', 1);
    }

    public function test_usd_invoice_adds_its_amount_in_mxn(): void
    {
        $invoice = $this->invoiceOn('2026-10-05', 'INV_ISSUED', '100.00', 'USD');
        $invoice->forceFill(['exchange_rate' => '18.500000'])->save();

        $this->dashboard('summary')
            ->assertOk()
            ->assertJsonPath('data.invoices', 1)
            ->assertJsonPath('data.invoiced_amount', '1850.00');
    }

    public function test_cancelled_invoice_is_listed_by_status_but_not_invoiced(): void
    {
        $this->invoiceOn('2026-10-05', 'INV_CANCELLED', '500.00');

        $this->dashboard('summary')->assertOk()->assertJsonPath('data.invoiced_amount', '0.00');

        $cancelled = collect($this->dashboard('invoices-by-status')->assertOk()->json('data'))
            ->firstWhere('code', 'INV_CANCELLED');
        $this->assertSame(1, $cancelled['count']);
        $this->assertSame('500.00', $cancelled['amount']);
    }

    public function test_only_applied_payments_add_to_the_paid_amount(): void
    {
        $invoice = $this->invoiceOn('2026-10-05', 'INV_ISSUED', '1000.00');
        $this->createPayment($invoice, 'PAY_APPLIED', '300.00', '2026-10-06');
        $this->createPayment($invoice, 'PAY_DRAFT', '200.00', '2026-10-06');
        $this->createPayment($invoice, 'PAY_APPLIED', '100.00', '2026-11-01');

        $this->dashboard('summary')->assertOk()->assertJsonPath('data.paid_amount', '300.00');
    }

    public function test_opportunities_by_status_lists_every_status_in_catalog_order(): void
    {
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-03 10:00:00');

        $rows = collect($this->dashboard('opportunities-by-status')->assertOk()->json('data'));

        $catalog = Status::query()->where('type', StatusType::Opportunity)->orderBy('order')->pluck('id')->all();
        $this->assertSame($catalog, $rows->pluck('status_id')->all());
        $this->assertSame(['count' => 2, 'amount' => '2000.00'], collect($rows->firstWhere('code', 'OPP_PROPOSAL'))->only('count', 'amount')->all());
        $this->assertSame(0, $rows->firstWhere('code', 'OPP_LOST')['count']);
    }

    public function test_top_customers_are_sorted_by_the_highest_of_invoiced_and_paid(): void
    {
        $small = $this->invoiceOn('2026-10-05', 'INV_ISSUED', '100.00');
        $big = $this->invoiceOn('2026-10-05', 'INV_ISSUED', '900.00');
        $paidOnly = $this->invoiceOn('2026-09-01', 'INV_ISSUED', '5000.00');
        $this->createPayment($paidOnly, 'PAY_APPLIED', '2000.00', '2026-10-07');

        $this->dashboard('top-customers', ['limit' => 2])
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', [
                'contact_id' => $paidOnly->contact_id,
                'name' => $paidOnly->contact->name,
                'invoiced_amount' => '0.00',
                'paid_amount' => '2000.00',
            ])
            ->assertJsonPath('data.1.contact_id', $big->contact_id);
        $this->dashboard('top-customers')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.2.contact_id', $small->contact_id);
    }

    public function test_sellers_show_amounts_and_the_goal_of_the_month_of_date_to(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 100]]);
        $this->createGoal($this->other, '2026-12', ['opportunities' => [2, 100]]);
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->invoiceOn('2026-10-05', 'INV_ISSUED', '1160.00');

        $this->dashboard('sellers')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', [
                'user_id' => $this->seller->id,
                'name' => 'Seller',
                'image_profile' => null,
                'invoiced_amount' => '1160.00',
                'paid_amount' => '0.00',
                'goal_period' => '2026-10',
                'goal_score' => '50.00',
                'goal_threshold_percent' => '50.00',
            ])
            ->assertJsonPath('data.1.user_id', $this->other->id)
            ->assertJsonPath('data.1.goal_score', null);
    }

    public function test_sales_goal_summary_amounts_match_the_sellers_of_the_month(): void
    {
        $this->createGoal($this->seller, '2026-10', ['opportunities' => [2, 100]]);
        $this->createGoal($this->other, '2026-10', ['opportunities' => [2, 100]]);
        $invoice = $this->invoiceOn('2026-10-05', 'INV_ISSUED', '1000.00');
        $this->invoiceOn('2026-10-31', 'INV_ISSUED', '500.00', 'USD');
        $this->invoiceOn('2026-09-30', 'INV_ISSUED', '700.00');
        $this->invoiceOn('2026-10-06', 'INV_CANCELLED', '300.00');
        $this->createPayment($invoice, 'PAY_APPLIED', '300.00', '2026-10-06');
        $this->createPayment($invoice, 'PAY_DRAFT', '200.00', '2026-10-06');
        $this->createPayment($invoice, 'PAY_APPLIED', '100.00', '2026-11-01');

        $dashboard = collect($this->dashboard('sellers')->assertOk()->json('data'))->keyBy('user_id');
        $summary = collect($this->api()->getJson('/api/sales-goals/summary?period=2026-10')->assertOk()->json('data.sellers'))
            ->keyBy('user.id');

        foreach ([$this->seller->id, $this->other->id] as $userId) {
            $this->assertSame($dashboard[$userId]['invoiced_amount'], $summary[$userId]['invoiced_amount']);
            $this->assertSame($dashboard[$userId]['paid_amount'], $summary[$userId]['paid_amount']);
        }

        $this->assertSame('300.00', $summary[$this->seller->id]['paid_amount']);
        $this->assertSame('0.00', $summary[$this->other->id]['invoiced_amount']);
        $this->assertSame('0.00', $summary[$this->other->id]['paid_amount']);
    }

    public function test_sellers_is_forbidden_for_non_admin(): void
    {
        $this->dashboard('sellers', [], $this->seller)->assertForbidden();
    }

    public function test_dashboard_requires_the_module_permission(): void
    {
        $this->dashboard('summary', [], $this->other)->assertForbidden();
    }

    public function test_invalid_dates_are_rejected(): void
    {
        $this->dashboard('summary', ['date_from' => '2026-10-31', 'date_to' => '2026-10-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_to');
        $this->dashboard('summary', ['date_from' => '01/10/2026'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_from');
    }

    public function test_listings_filter_quotes_invoices_and_payments_by_the_sale_owner(): void
    {
        $this->createQuote($this->seller, 'QT_SENT', '2026-10-03 10:00:00');
        $this->createQuote($this->other, 'QT_SENT', '2026-10-03 10:00:00');
        $invoice = $this->invoiceOn('2026-10-05', 'INV_ISSUED', '1000.00');
        $otherInvoice = $this->createInvoice($this->other, 'INV_ISSUED', null);
        $this->createPayment($invoice, 'PAY_APPLIED', '100.00', '2026-10-06');
        $this->createPayment($otherInvoice, 'PAY_APPLIED', '100.00', '2026-10-06');

        $filter = 'filter[user_id]='.$this->seller->id;
        $this->api()->getJson("/api/quotes?{$filter}")->assertOk()->assertJsonCount(1, 'data');
        $this->api()->getJson("/api/invoices?{$filter}")->assertOk()->assertJsonCount(1, 'data');
        $this->api()->getJson("/api/payments?{$filter}")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_receivables_put_each_invoice_in_its_bucket(): void
    {
        $this->invoiceDue('2026-08-31', '1000.00');
        $this->invoiceDue('2026-11-30', '500.00');
        $this->invoiceDue('2026-10-15', '300.00');
        $partial = $this->invoiceDue('2026-10-14', '1000.00');
        $this->createPayment($partial, 'PAY_APPLIED', '400.00', '2026-10-10');

        $this->asOf('receivables')
            ->assertOk()
            ->assertExactJson(['data' => [
                'as_of' => '2026-10-15',
                'currency' => 'MXN',
                'total' => ['count' => 4, 'amount' => '2400.00'],
                'overdue' => ['count' => 2, 'amount' => '1600.00'],
                'buckets' => [
                    ['key' => 'current', 'count' => 2, 'amount' => '800.00'],
                    ['key' => '1_30', 'count' => 1, 'amount' => '600.00'],
                    ['key' => '31_60', 'count' => 1, 'amount' => '1000.00'],
                    ['key' => '61_90', 'count' => 0, 'amount' => '0.00'],
                    ['key' => '90_plus', 'count' => 0, 'amount' => '0.00'],
                ],
            ]]);
    }

    public function test_cancelled_and_paid_invoices_are_not_receivable(): void
    {
        $this->invoiceDue('2026-08-31', '1000.00', 'INV_CANCELLED');
        $paid = $this->invoiceDue('2026-08-31', '1000.00');
        $this->createPayment($paid, 'PAY_APPLIED', '1000.00', '2026-09-01');

        $this->asOf('receivables')
            ->assertOk()
            ->assertJsonPath('data.total', ['count' => 0, 'amount' => '0.00'])
            ->assertJsonPath('data.buckets.*.key', array_keys(Invoice::RECEIVABLE_BUCKETS));
    }

    public function test_usd_receivable_adds_its_balance_in_mxn(): void
    {
        $this->invoiceDue('2026-06-01', '100.00', currency: 'USD')
            ->forceFill(['exchange_rate' => '18.500000'])
            ->save();

        $this->asOf('receivables')
            ->assertOk()
            ->assertJsonPath('data.buckets.4', ['key' => '90_plus', 'count' => 1, 'amount' => '1850.00'])
            ->assertJsonPath('data.overdue.amount', '1850.00');
    }

    public function test_invoice_listing_returns_the_invoices_of_a_receivable_bucket(): void
    {
        $inBucket = $this->invoiceDue('2026-08-31', '1000.00');
        $this->invoiceDue('2026-10-01', '1000.00');
        $this->invoiceDue('2026-08-31', '1000.00', 'INV_CANCELLED');
        $this->invoiceDue('2026-11-30', '1000.00');

        $this->api()->getJson('/api/invoices?filter[receivable]=31_60&filter[as_of]=2026-10-15')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$inBucket->id]);
        $this->api()->getJson('/api/invoices?filter[receivable]=overdue&filter[as_of]=2026-10-15')
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->api()->getJson('/api/invoices?filter[receivable]=all')->assertOk()->assertJsonCount(3, 'data');
        $this->api()->getJson('/api/invoices?filter[receivable]=late')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.receivable');
    }

    public function test_alerts_count_open_events_expiring_quotes_and_overdue_invoices(): void
    {
        $this->createEvent($this->seller, 'EV_COMPLETED', '2026-10-14 10:00:00');
        $overdue = $this->createEvent($this->seller, 'EV_PENDING', '2026-10-14 10:00:00');
        $this->createEvent($this->seller, 'EV_RESCHEDULED', '2026-10-15 18:00:00');
        $this->createEvent($this->seller, 'EV_CANCELLED', '2026-10-15 09:00:00');
        $this->createEvent($this->seller, 'EV_PENDING', '2026-10-16 09:00:00');
        $this->quoteExpiring('2026-10-22', 'QT_SENT');
        $this->quoteExpiring('2026-10-23', 'QT_SENT');
        $this->quoteExpiring('2026-10-20', 'QT_EXPIRED');
        $this->invoiceDue('2026-08-31', '1000.00');

        $this->asOf('alerts')
            ->assertOk()
            ->assertExactJson(['data' => [
                'as_of' => '2026-10-15',
                'overdue_events' => 1,
                'today_events' => 1,
                'expiring_quotes' => 1,
                'overdue_invoices' => ['count' => 1, 'amount' => '1000.00'],
                'currency' => 'MXN',
            ]]);
        $this->asOf('alerts', ['expiring_days' => 8])->assertOk()->assertJsonPath('data.expiring_quotes', 2);
        $this->api()->getJson('/api/events?filter[agenda]=overdue&filter[as_of]=2026-10-15')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$overdue->id]);
        $this->api()->getJson('/api/quotes?filter[open]=1&filter[expiration_date]=2026-10-15,2026-10-22')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_win_rate_and_sales_cycle_of_the_closed_opportunities(): void
    {
        $this->closedOpportunity('OPP_WON', '2026-10-01 10:00:00', '2026-10-11 10:00:00', 1000);
        $this->closedOpportunity('OPP_WON', '2026-09-20 10:00:00', '2026-10-10 10:00:00', 2000);
        $this->closedOpportunity('OPP_WON', '2026-10-05 10:00:00', '2026-10-05 22:00:00', 3000);
        $this->closedOpportunity('OPP_LOST', '2026-10-01 10:00:00', '2026-10-03 10:00:00', 500);
        $this->closedOpportunity('OPP_WON', '2026-08-01 10:00:00', '2026-09-30 10:00:00', 9000);

        $this->dashboard('win-rate')
            ->assertOk()
            ->assertExactJson(['data' => [
                'won' => 3,
                'lost' => 1,
                'win_rate' => '75.00',
                'won_amount' => '6000.00',
                'lost_amount' => '500.00',
                'avg_won_amount' => '2000.00',
                'avg_cycle_days' => '10.17',
                'currency' => 'MXN',
            ]]);
        $this->api()->getJson('/api/opportunities?filter[outcome]=won&filter[closed_at]=2026-10-01,2026-10-31')
            ->assertOk()
            ->assertJsonCount(3, 'data');
        $this->api()->getJson('/api/opportunities?filter[outcome]=open')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.outcome');
    }

    public function test_win_rate_without_closed_opportunities_is_null(): void
    {
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');

        $this->dashboard('win-rate')
            ->assertOk()
            ->assertJsonPath('data.won', 0)
            ->assertJsonPath('data.win_rate', null)
            ->assertJsonPath('data.avg_won_amount', null)
            ->assertJsonPath('data.avg_cycle_days', null);
    }

    public function test_summary_adds_the_previous_period_only_when_asked(): void
    {
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-02 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-02 10:00:00');
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-20 10:00:00');

        $this->dashboard('summary')->assertOk()->assertJsonMissingPath('data.previous');
        $this->dashboard('summary', ['compare_from' => '2026-09-01', 'compare_to' => '2026-09-13'])
            ->assertOk()
            ->assertJsonPath('data.opportunities', 1)
            ->assertJsonPath('data.previous.opportunities', 1)
            ->assertJsonPath('data.previous.paid_amount', '0.00')
            ->assertJsonMissingPath('data.previous.currency');
        $this->dashboard('summary', ['compare_from' => '2026-09-13', 'compare_to' => '2026-09-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('compare_to');
        $this->dashboard('summary', ['compare_from' => '2026-09-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('compare_to');
    }

    public function test_non_admin_gets_their_own_data_in_the_as_of_and_win_rate_widgets(): void
    {
        $this->invoiceDue('2026-08-31', '1000.00');
        $this->createInvoice($this->other, 'INV_ISSUED', null)->forceFill(['due_date' => '2026-08-31'])->save();
        $this->createEvent($this->seller, 'EV_PENDING', '2026-10-14 10:00:00');
        $this->createEvent($this->other, 'EV_PENDING', '2026-10-14 10:00:00');
        $this->closedOpportunity('OPP_WON', '2026-10-01 10:00:00', '2026-10-05 10:00:00', 1000);
        $this->closedOpportunity('OPP_WON', '2026-10-01 10:00:00', '2026-10-05 10:00:00', 1000, $this->other);

        $asOther = ['user_id' => $this->other->id];
        $this->asOf('receivables', $asOther, $this->seller)->assertOk()->assertJsonPath('data.total.count', 1);
        $this->asOf('alerts', $asOther, $this->seller)
            ->assertOk()
            ->assertJsonPath('data.overdue_events', 1)
            ->assertJsonPath('data.overdue_invoices.count', 1);
        $this->dashboard('win-rate', $asOther, $this->seller)->assertOk()->assertJsonPath('data.won', 1);
        $this->asOf('receivables')->assertOk()->assertJsonPath('data.total.count', 2);
    }

    public function test_as_of_is_required_and_validated(): void
    {
        $this->asOf('receivables', ['as_of' => null])->assertUnprocessable()->assertJsonValidationErrors('as_of');
        $this->asOf('alerts', ['as_of' => '15/10/2026'])->assertUnprocessable()->assertJsonValidationErrors('as_of');
        $this->asOf('alerts', ['expiring_days' => 31])->assertUnprocessable()->assertJsonValidationErrors('expiring_days');
        $this->api()->getJson('/api/events?filter[agenda]=tomorrow')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.agenda');
    }

    public function test_new_widgets_require_the_module_permission(): void
    {
        $this->asOf('receivables', [], $this->other)->assertForbidden();
        $this->asOf('alerts', [], $this->other)->assertForbidden();
        $this->dashboard('win-rate', [], $this->other)->assertForbidden();
    }

    private function invoiceDue(string $dueDate, string $total, string $status = 'INV_ISSUED', string $currency = 'MXN'): Invoice
    {
        $invoice = $this->createInvoice($this->seller, $status, null, $total, '0.00', $currency);
        $invoice->forceFill(['due_date' => $dueDate])->save();

        return $invoice;
    }

    private function quoteExpiring(string $date, string $status): void
    {
        $this->createQuote($this->seller, $status, '2026-10-01 10:00:00')
            ->forceFill(['expiration_date' => $date])
            ->save();
    }

    private function closedOpportunity(string $status, string $createdAt, string $closedAt, int $amount, ?User $seller = null): void
    {
        $this->createOpportunity($seller ?? $this->seller, $status, $createdAt)
            ->forceFill(['closed_at' => $closedAt, 'amount' => $amount])
            ->save();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function asOf(string $endpoint, array $query = [], ?User $user = null): TestResponse
    {
        $query = ['as_of' => '2026-10-15', ...$query];

        return $this->api($user)->getJson("/api/dashboard/{$endpoint}?".http_build_query($query));
    }

    private function invoiceOn(string $date, string $status, string $total, string $currency = 'MXN'): Invoice
    {
        $invoice = $this->createInvoice($this->seller, $status, null, $total, '0.00', $currency);
        $invoice->forceFill(['invoice_date' => $date])->save();

        return $invoice;
    }

    private function createPayment(Invoice $invoice, string $status, string $amount, string $date): Payment
    {
        return $this->insert(new Payment, [
            'slug' => $this->nextFolio('PY'),
            'invoice_id' => $invoice->id,
            'contact_id' => $invoice->contact_id,
            'sale_id' => $invoice->sale_id,
            'status_id' => $this->statusId($status),
            'payment_date' => $date,
            'amount' => $amount,
            'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
            'exchange_rate' => 1,
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'created_by' => $this->admin->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function dashboard(string $endpoint, array $query = [], ?User $user = null): TestResponse
    {
        $query = ['date_from' => '2026-10-01', 'date_to' => '2026-10-31', ...$query];

        return $this->api($user)->getJson("/api/dashboard/{$endpoint}?".http_build_query($query));
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
