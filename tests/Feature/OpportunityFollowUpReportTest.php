<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Currency;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Quote;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsSalesGoalRecords;
use Tests\TestCase;

class OpportunityFollowUpReportTest extends TestCase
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
        $this->grantPermission($this->seller, 'GET_REPORT_OPPORTUNITY_FOLLOW_UP');
    }

    public function test_it_lists_opportunities_created_or_with_activity_in_the_period(): void
    {
        $created = $this->opportunity('2026-10-02 10:00:00');
        $paid = $this->opportunity('2026-08-01 10:00:00');
        $invoice = $this->invoice($paid, 'INV_ISSUED', '1000.00', '2026-08-02 10:00:00');
        $this->payment($invoice, 'PAY_APPLIED', '100.00', '2026-10-05 10:00:00');
        $followedUp = $this->opportunity('2026-08-01 10:00:00');
        $this->event($followedUp, 'EV_COMPLETED', '2026-10-06 10:00:00', '2026-10-06 10:00:00');
        $quiet = $this->opportunity('2026-08-01 10:00:00');
        $this->quote($quiet, 'QT_SENT', '500.00', '2026-09-01 10:00:00');

        $slugs = collect($this->report()->assertOk()->json('data'))->pluck('slug')->sort()->values()->all();

        $this->assertSame(collect([$created, $paid, $followedUp])->pluck('slug')->sort()->values()->all(), $slugs);
    }

    public function test_amount_comes_from_the_invoices_then_the_accepted_quote_then_the_opportunity(): void
    {
        $invoiced = $this->opportunity('2026-10-02 10:00:00');
        $this->quote($invoiced, 'QT_ACCEPTED', '999.00', '2026-10-03 10:00:00');
        $invoice = $this->invoice($invoiced, 'INV_ISSUED', '1160.00', '2026-10-04 10:00:00');
        $quoted = $this->opportunity('2026-10-02 10:00:00');
        $this->quote($quoted, 'QT_ACCEPTED', '500.00', '2026-10-03 10:00:00');
        $this->quote($quoted, 'QT_DRAFT', '700.00', '2026-10-04 10:00:00');
        $cancelledInvoice = $this->opportunity('2026-10-02 10:00:00');
        $this->quote($cancelledInvoice, 'QT_ACCEPTED', '800.00', '2026-10-03 10:00:00');
        $this->invoice($cancelledInvoice, 'INV_CANCELLED', '800.00', '2026-10-04 10:00:00');
        $estimated = $this->opportunity('2026-10-02 10:00:00');
        $this->quote($estimated, 'QT_SENT', '300.00', '2026-10-03 10:00:00');

        $rows = $this->rows();

        $this->assertSame(['invoice', '1160.00', 'MXN'], $this->amountOf($rows[$invoiced->id]));
        $this->assertSame([$invoice->id, $invoice->slug], [$rows[$invoiced->id]['invoice_id'], $rows[$invoiced->id]['invoice_slug']]);
        $this->assertSame('INV_ISSUED', $rows[$invoiced->id]['invoice_status']['code']);
        $this->assertSame('2026-12-31', substr($rows[$invoiced->id]['invoice_due_date'], 0, 10));
        $this->assertSame(['quote', '500.00', 'MXN'], $this->amountOf($rows[$quoted->id]));
        $this->assertSame(['quote', '800.00', 'MXN'], $this->amountOf($rows[$cancelledInvoice->id]));
        $this->assertNull($rows[$cancelledInvoice->id]['invoice_id']);
        $this->assertSame(['opportunity', '1000.00', 'MXN'], $this->amountOf($rows[$estimated->id]));
        $this->assertSame('1000.00', $rows[$estimated->id]['balance']);
    }

    public function test_paid_and_balance_count_only_applied_payments(): void
    {
        $opportunity = $this->opportunity('2026-10-02 10:00:00');
        $invoice = $this->invoice($opportunity, 'INV_ISSUED', '1000.00', '2026-10-03 10:00:00');
        $this->payment($invoice, 'PAY_APPLIED', '300.00', '2026-10-04 10:00:00');
        $this->payment($invoice, 'PAY_DRAFT', '200.00', '2026-10-05 10:00:00');

        $row = $this->rows()[$opportunity->id];

        $this->assertSame(['1000.00', '300.00', '700.00'], [$row['amount'], $row['paid_amount'], $row['balance']]);
        $this->assertSame(1, $row['payments_count']);
    }

    public function test_drafts_are_listed_but_left_out_of_the_amount_and_the_cards(): void
    {
        $prospect = $this->opportunity('2026-10-02 10:00:00', 'OPP_PROSPECTING');
        $drafted = $this->opportunity('2026-10-02 10:00:00');
        $this->quote($drafted, 'QT_ACCEPTED', '500.00', '2026-10-03 10:00:00');
        $this->invoice($drafted, 'INV_DRAFT', '900.00', '2026-10-04 10:00:00');

        $rows = $this->rows();

        $this->assertArrayHasKey($prospect->id, $rows);
        $this->assertSame(['quote', '500.00', 'MXN'], $this->amountOf($rows[$drafted->id]));
        $this->assertNull($rows[$drafted->id]['invoice_id']);
        $this->report('/summary')
            ->assertOk()
            ->assertJsonPath('data.opportunities', 1)
            ->assertJsonPath('data.amount', '500.00');
    }

    public function test_a_deleted_draft_status_still_leaves_its_invoices_out_of_the_amount(): void
    {
        $drafted = $this->opportunity('2026-10-02 10:00:00');
        $this->quote($drafted, 'QT_ACCEPTED', '500.00', '2026-10-03 10:00:00');
        $this->invoice($drafted, 'INV_DRAFT', '900.00', '2026-10-04 10:00:00');
        Status::query()->where('code', 'INV_DRAFT')->firstOrFail()->delete();

        $row = $this->rows()[$drafted->id];

        $this->assertSame(['quote', '500.00', 'MXN'], $this->amountOf($row));
        $this->assertNull($row['invoice_id']);
    }

    public function test_a_usd_invoice_keeps_its_currency_and_the_summary_adds_it_in_mxn(): void
    {
        $opportunity = $this->opportunity('2026-10-02 10:00:00');
        $invoice = $this->invoice($opportunity, 'INV_ISSUED', '100.00', '2026-10-03 10:00:00', 'USD', '18.500000');
        $this->payment($invoice, 'PAY_APPLIED', '925.00', '2026-10-04 10:00:00');

        $row = $this->rows()[$opportunity->id];

        $this->assertSame(['invoice', '100.00', 'USD'], $this->amountOf($row));
        $this->assertSame(['50.00', '50.00'], [$row['paid_amount'], $row['balance']]);
        $this->report('/summary')
            ->assertOk()
            ->assertExactJson(['data' => [
                'opportunities' => 1,
                'amount' => '1850.00',
                'paid_amount' => '925.00',
                'balance' => '925.00',
                'currency' => 'MXN',
            ]]);
    }

    public function test_several_invoices_add_up_and_the_latest_one_is_shown(): void
    {
        $opportunity = $this->opportunity('2026-10-02 10:00:00');
        $this->invoice($opportunity, 'INV_ISSUED', '1000.00', '2026-10-03 10:00:00', invoiceDate: '2026-10-03');
        $latest = $this->invoice($opportunity, 'INV_ISSUED', '500.00', '2026-10-04 10:00:00', invoiceDate: '2026-10-05');

        $row = $this->rows()[$opportunity->id];

        $this->assertSame('1500.00', $row['amount']);
        $this->assertSame($latest->id, $row['invoice_id']);
        $this->assertSame(2, $row['invoices_count']);
    }

    public function test_counts_last_activity_and_next_follow_up(): void
    {
        $opportunity = $this->opportunity('2026-10-02 10:00:00');
        $this->quote($opportunity, 'QT_SENT', '100.00', '2026-10-03 10:00:00');
        $this->quote($opportunity, 'QT_DRAFT', '100.00', '2026-10-04 10:00:00');
        $this->event($opportunity, 'EV_PENDING', '2026-10-08 10:00:00', '2026-10-25 10:00:00');
        $this->event($opportunity, 'EV_RESCHEDULED', '2026-10-09 10:00:00', '2026-10-20 10:00:00');
        $this->event($opportunity, 'EV_COMPLETED', '2026-10-10 10:00:00', '2026-10-01 10:00:00');

        $row = $this->rows()[$opportunity->id];

        // The draft quote and the pending event are activity and a follow-up, but not counted.
        $this->assertSame([1, 0, 2], [$row['quotes_count'], $row['payments_count'], $row['events_count']]);
        $this->assertSame('2026-10-20', substr($row['next_event_at'], 0, 10));
        $this->assertSame('2026-10-10', substr($row['last_activity_at'], 0, 10));
        $this->assertSame(5, $row['idle_days']);
    }

    public function test_a_lost_opportunity_without_invoice_has_no_balance(): void
    {
        $opportunity = $this->opportunity('2026-10-02 10:00:00', 'OPP_LOST');

        $row = $this->rows()[$opportunity->id];

        $this->assertSame(['1000.00', '0.00'], [$row['amount'], $row['balance']]);
        $this->report('/summary')->assertOk()->assertJsonPath('data.balance', '0.00');
    }

    public function test_it_sorts_and_filters_by_the_calculated_columns(): void
    {
        $small = $this->opportunity('2026-10-02 10:00:00');
        $this->invoice($small, 'INV_ISSUED', '100.00', '2026-10-03 10:00:00');
        $big = $this->opportunity('2026-10-02 10:00:00');
        $this->invoice($big, 'INV_ISSUED', '900.00', '2026-10-03 10:00:00');
        $usd = $this->opportunity('2026-10-02 10:00:00');
        $this->invoice($usd, 'INV_ISSUED', '50.00', '2026-10-03 10:00:00', 'USD', '18.500000');

        $this->report('', ['sort' => '-balance'])
            ->assertOk()
            ->assertJsonPath('data.0.id', $big->id)
            ->assertJsonPath('data.2.id', $usd->id);
        $this->report('', ['filter' => ['balance' => '900']])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $big->id);
        $this->report('', ['filter' => ['currency_id' => (string) Currency::query()->where('slug', 'USD')->value('id')]])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $usd->id);
        $this->report('', ['filter' => ['quotes_count' => '0', 'slug' => $small->slug]])->assertOk()->assertJsonCount(1, 'data');
        $this->report('', ['filter' => ['unknown' => 'x']])->assertUnprocessable();
    }

    public function test_non_admin_users_only_get_their_own_opportunities(): void
    {
        $own = $this->opportunity('2026-10-02 10:00:00');
        $foreign = $this->opportunity('2026-10-02 10:00:00', seller: $this->other);

        $this->report('', [], $this->seller)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        $this->report('/summary', [], $this->seller)->assertOk()->assertJsonPath('data.opportunities', 1);
        $this->api($this->seller)->getJson("/api/reports/opportunity-follow-up/{$foreign->id}")->assertNotFound();
    }

    public function test_the_detail_lists_every_quote_payment_and_event_of_the_opportunity(): void
    {
        $opportunity = $this->opportunity('2026-10-02 10:00:00');
        $this->quote($opportunity, 'QT_ACCEPTED', '100.00', '2026-10-03 10:00:00');
        $this->quote($opportunity, 'QT_REJECTED', '100.00', '2026-10-04 10:00:00');
        $invoice = $this->invoice($opportunity, 'INV_ISSUED', '100.00', '2026-10-05 10:00:00');
        $this->payment($invoice, 'PAY_APPLIED', '50.00', '2026-10-06 10:00:00');
        $this->payment($invoice, 'PAY_CANCEL', '50.00', '2026-10-07 10:00:00');
        $this->event($opportunity, 'EV_COMPLETED', '2026-10-08 10:00:00', '2026-10-08 10:00:00');
        $this->event($opportunity, 'EV_CANCELLED', '2026-10-09 10:00:00', '2026-10-09 10:00:00');
        $unrelated = $this->opportunity('2026-10-02 10:00:00');
        $this->quote($unrelated, 'QT_SENT', '100.00', '2026-10-03 10:00:00');

        $this->api($this->seller)
            ->getJson("/api/reports/opportunity-follow-up/{$opportunity->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.quotes')
            ->assertJsonCount(2, 'data.payments')
            ->assertJsonCount(2, 'data.events')
            ->assertJsonPath('data.quotes.0.status.code', 'QT_REJECTED')
            ->assertJsonPath('data.payments.0.invoice.id', $invoice->id)
            ->assertJsonPath('data.events.0.status.code', 'EV_CANCELLED');
    }

    public function test_it_requires_the_permission_and_a_valid_period(): void
    {
        $opportunity = $this->opportunity('2026-10-02 10:00:00');

        $this->report('', [], $this->other)->assertForbidden();
        $this->report('/summary', [], $this->other)->assertForbidden();
        $this->api($this->other)->getJson("/api/reports/opportunity-follow-up/{$opportunity->id}")->assertForbidden();
        $this->api()->getJson('/api/reports/opportunity-follow-up')->assertUnprocessable()->assertJsonValidationErrors(['date_from', 'date_to']);
        $this->report('', ['date_from' => '2026-10-31', 'date_to' => '2026-10-01'])->assertUnprocessable();
    }

    private function opportunity(string $createdAt, string $status = 'OPP_PROPOSAL', ?User $seller = null): Opportunity
    {
        $opportunity = $this->createOpportunity($seller ?? $this->seller, $status, $createdAt);
        $opportunity->forceFill(['updated_at' => $createdAt])->save();

        return $opportunity;
    }

    private function quote(Opportunity $opportunity, string $status, string $total, string $createdAt): Quote
    {
        return $this->insert(new Quote, [
            'slug' => $this->nextFolio('QT'),
            'sale_id' => $opportunity->sale_id,
            'contact_id' => $opportunity->contact_id,
            'expiration_date' => '2026-12-31',
            'status_id' => $this->statusId($status),
            'currency_id' => $this->currencyId('MXN'),
            'exchange_rate' => 1,
            'subtotal' => $total,
            'tax' => '0.00',
            'total' => $total,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function invoice(
        Opportunity $opportunity,
        string $status,
        string $total,
        string $createdAt,
        string $currency = 'MXN',
        string $rate = '1',
        string $invoiceDate = '2026-10-01',
    ): Invoice {
        return $this->insert(new Invoice, [
            'slug' => $this->nextFolio('IN'),
            'sale_id' => $opportunity->sale_id,
            'contact_id' => $opportunity->contact_id,
            'invoice_date' => $invoiceDate,
            'due_date' => '2026-12-31',
            'status_id' => $this->statusId($status),
            'currency_id' => $this->currencyId($currency),
            'exchange_rate' => $rate,
            'subtotal' => $total,
            'tax' => '0.00',
            'total' => $total,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function payment(Invoice $invoice, string $status, string $amount, string $createdAt): Payment
    {
        return $this->insert(new Payment, [
            'slug' => $this->nextFolio('PY'),
            'invoice_id' => $invoice->id,
            'contact_id' => $invoice->contact_id,
            'sale_id' => $invoice->sale_id,
            'status_id' => $this->statusId($status),
            'payment_date' => substr($createdAt, 0, 10),
            'amount' => $amount,
            'currency_id' => $this->currencyId('MXN'),
            'exchange_rate' => 1,
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'created_by' => $this->admin->id,
            'created_at' => $createdAt,
        ]);
    }

    private function event(Opportunity $opportunity, string $status, string $createdAt, string $startAt): Event
    {
        return $this->insert(new Event, [
            'slug' => $this->nextFolio('EV'),
            'contact_id' => $opportunity->contact_id,
            'sale_id' => $opportunity->sale_id,
            'opportunity_id' => $opportunity->id,
            'name' => 'Call',
            'event_type_id' => EventType::query()->value('id'),
            'status_id' => $this->statusId($status),
            'start_at' => $startAt,
            'user_id' => $this->seller->id,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{0: string, 1: string, 2: string}
     */
    private function amountOf(array $row): array
    {
        return [$row['amount_source'], $row['amount'], $row['currency']['slug']];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        return collect($this->report()->assertOk()->json('data'))->keyBy('id')->all();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function report(string $endpoint = '', array $query = [], ?User $user = null): TestResponse
    {
        $query = ['date_from' => '2026-10-01', 'date_to' => '2026-10-31', ...$query];

        return $this->api($user)->getJson("/api/reports/opportunity-follow-up{$endpoint}?".http_build_query($query));
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
