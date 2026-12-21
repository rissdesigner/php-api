<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsSalesGoalRecords;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use BuildsSalesGoalRecords, RefreshDatabase;

    private User $admin;

    private User $seller;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-15 12:00:00'));
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin', 'language' => Language::English]);
        $this->seller = User::factory()->create(['role' => 'user', 'name' => 'Seller', 'language' => Language::English]);
        $this->other = User::factory()->create(['role' => 'user', 'name' => 'Other', 'language' => Language::English]);
        $this->grantPermission($this->seller, 'GET_REPORT_SALES');
    }

    public function test_it_lists_the_invoices_dated_in_the_period_with_paid_and_balance_at_its_end(): void
    {
        $invoice = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-10');
        $this->payment($invoice, 'PAY_APPLIED', '300.00', '2026-10-12');
        $this->payment($invoice, 'PAY_DRAFT', '200.00', '2026-10-13');
        $this->payment($invoice, 'PAY_APPLIED', '100.00', '2026-11-05');
        $this->invoice($this->seller, 'INV_ISSUED', '500.00', '2026-09-30', createdAt: '2026-10-05 10:00:00');

        $this->report('/invoices')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $invoice->id)
            ->assertJsonPath('data.0.paid_amount', '300.00')
            ->assertJsonPath('data.0.balance', '700.00')
            ->assertJsonPath('data.0.payments_count', 2)
            ->assertJsonPath('data.0.user_id', $this->seller->id)
            ->assertJsonPath('data.0.user_name', 'Seller')
            ->assertJsonPath('data.0.status.code', 'INV_ISSUED');
    }

    public function test_cancelled_invoices_are_listed_without_balance_and_left_out_of_the_totals(): void
    {
        $live = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-10');
        $cancelled = $this->invoice($this->seller, 'INV_CANCELLED', '500.00', '2026-10-11');

        $rows = $this->rows('/invoices');

        $this->assertSame('1000.00', $rows[$live->id]['balance']);
        $this->assertSame('0.00', $rows[$cancelled->id]['balance']);
        $this->report('/summary')
            ->assertOk()
            ->assertJsonPath('data.invoiced_amount', '1000.00')
            ->assertJsonPath('data.balance', '1000.00')
            ->assertJsonPath('data.invoices', 2);
    }

    public function test_a_usd_invoice_keeps_its_currency_and_the_totals_are_in_mxn(): void
    {
        $invoice = $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-10', 'USD', '18.500000');
        $this->payment($invoice, 'PAY_APPLIED', '925.00', '2026-10-12');

        $row = $this->rows('/invoices')[$invoice->id];

        $this->assertSame(['USD', '50.00', '50.00'], [$row['currency']['slug'], $row['paid_amount'], $row['balance']]);
        $this->report('/summary')
            ->assertOk()
            ->assertJsonPath('data.currency', 'MXN')
            ->assertJsonPath('data.invoiced_amount', '1850.00')
            ->assertJsonPath('data.invoiced_paid_amount', '925.00')
            ->assertJsonPath('data.balance', '925.00')
            ->assertJsonPath('data.collected_amount', '925.00');
    }

    public function test_it_lists_the_payments_of_the_period_and_what_was_collected(): void
    {
        $old = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-09-10');
        $applied = $this->payment($old, 'PAY_APPLIED', '300.00', '2026-10-05', 'USD', '18.500000');
        $this->payment($old, 'PAY_DRAFT', '50.00', '2026-10-06');
        $withoutInvoice = $this->payment(null, 'PAY_APPLIED', '200.00', '2026-10-07');
        $this->payment($old, 'PAY_APPLIED', '100.00', '2026-11-01');

        $rows = $this->rows('/payments');

        $this->assertCount(3, $rows);
        $this->assertSame(['5550.00', $this->seller->id, 'Seller'], [$rows[$applied->id]['amount_mxn'], $rows[$applied->id]['user_id'], $rows[$applied->id]['user_name']]);
        $this->assertSame([$this->admin->id, 'Admin'], [$rows[$withoutInvoice->id]['user_id'], $rows[$withoutInvoice->id]['user_name']]);
        $this->report('/summary')
            ->assertOk()
            ->assertJsonPath('data.collected_amount', '5750.00')
            ->assertJsonPath('data.invoiced_paid_amount', '0.00')
            ->assertJsonPath('data.payments', 2);
    }

    public function test_draft_invoices_and_payments_are_listed_but_left_out_of_the_totals(): void
    {
        $issued = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-10');
        $draft = $this->invoice($this->seller, 'INV_DRAFT', '500.00', '2026-10-11');
        $draftPayment = $this->payment($issued, 'PAY_DRAFT', '200.00', '2026-10-12');

        $this->assertEqualsCanonicalizing([$issued->id, $draft->id], array_keys($this->rows('/invoices')));
        $this->assertSame([$draftPayment->id], array_keys($this->rows('/payments')));
        $this->report('/summary')
            ->assertOk()
            ->assertJsonPath('data.invoiced_amount', '1000.00')
            ->assertJsonPath('data.balance', '1000.00')
            ->assertJsonPath('data.invoices', 1)
            ->assertJsonPath('data.payments', 0)
            ->assertJsonPath('data.sellers', [
                ['user_id' => $this->seller->id, 'name' => 'Seller', 'invoiced_amount' => '1000.00', 'paid_amount' => '0.00'],
            ]);
    }

    public function test_the_invoice_of_a_payment_has_its_balance_at_the_end_of_the_period(): void
    {
        $invoice = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-09-10');
        $october = $this->payment($invoice, 'PAY_APPLIED', '400.00', '2026-10-10');
        $this->payment($invoice, 'PAY_APPLIED', '600.00', '2026-11-05');

        $this->assertSame('600.00', $this->rows('/payments')[$october->id]['invoice']['balance']);
    }

    public function test_sold_and_collected_match_the_dashboard(): void
    {
        $invoice = $this->invoice($this->seller, 'INV_ISSUED', '1160.00', '2026-10-10', 'USD', '18.500000');
        $this->payment($invoice, 'PAY_APPLIED', '500.00', '2026-10-12');
        $this->invoice($this->other, 'INV_CANCELLED', '700.00', '2026-10-13');
        $old = $this->invoice($this->other, 'INV_ISSUED', '900.00', '2026-09-13');
        $this->payment($old, 'PAY_APPLIED', '400.00', '2026-10-14');

        $dashboard = app(DashboardService::class)->summary(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31')->endOfDay(), null);

        $this->report('/summary')
            ->assertOk()
            ->assertJsonPath('data.invoiced_amount', $dashboard['invoiced_amount'])
            ->assertJsonPath('data.collected_amount', $dashboard['paid_amount']);
    }

    public function test_quotes_count_the_origin_quote_of_the_invoices_whatever_its_date(): void
    {
        $sale = $this->sale($this->seller);
        $quote = $this->quote($sale, '2026-08-01 10:00:00');
        $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-10', sale: $sale, quote: $quote);
        $this->invoice($this->seller, 'INV_CANCELLED', '100.00', '2026-10-11', sale: $sale, quote: $quote);
        $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-12');
        $this->quote($this->sale($this->seller), '2026-10-05 10:00:00');

        $this->report('/summary')->assertOk()->assertJsonPath('data.quotes', 1)->assertJsonPath('data.invoices', 3);
        $this->report('/invoices', ['filter' => ['quote_slug' => $quote->slug]])->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_the_chart_adds_sold_and_collected_per_seller(): void
    {
        $small = $this->invoice($this->seller, 'INV_ISSUED', '300.00', '2026-10-10');
        $this->payment($small, 'PAY_APPLIED', '100.00', '2026-10-11');
        $this->invoice($this->other, 'INV_ISSUED', '900.00', '2026-10-12');
        $this->invoice($this->other, 'INV_CANCELLED', '5000.00', '2026-10-13');

        $this->report('/summary')
            ->assertOk()
            ->assertJsonPath('data.invoiced_amount', '1200.00')
            ->assertJsonPath('data.invoiced_paid_amount', '100.00')
            ->assertJsonPath('data.sellers', [
                ['user_id' => $this->other->id, 'name' => 'Other', 'invoiced_amount' => '900.00', 'paid_amount' => '0.00'],
                ['user_id' => $this->seller->id, 'name' => 'Seller', 'invoiced_amount' => '300.00', 'paid_amount' => '100.00'],
            ]);
    }

    public function test_non_admin_users_only_get_their_own_sales(): void
    {
        $own = $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-10');
        $this->payment($own, 'PAY_APPLIED', '40.00', '2026-10-11');
        $foreign = $this->invoice($this->other, 'INV_ISSUED', '900.00', '2026-10-12');
        $this->payment($foreign, 'PAY_APPLIED', '90.00', '2026-10-13');
        $this->payment(null, 'PAY_APPLIED', '10.00', '2026-10-14');

        $this->report('/invoices', [], $this->seller)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        $this->report('/payments', [], $this->seller)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount', '40.00');
        $this->report('/summary', [], $this->seller)
            ->assertOk()
            ->assertJsonPath('data.invoiced_amount', '100.00')
            ->assertJsonPath('data.collected_amount', '40.00')
            ->assertJsonCount(1, 'data.sellers');
        $this->report("/invoices/{$own->id}/payments", [], $this->seller)->assertOk();
        $this->report("/invoices/{$foreign->id}/payments", [], $this->seller)->assertNotFound();
    }

    public function test_the_detail_lists_every_payment_and_flags_the_ones_in_paid(): void
    {
        $invoice = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-10');
        $counted = $this->payment($invoice, 'PAY_APPLIED', '300.00', '2026-10-12');
        $draft = $this->payment($invoice, 'PAY_DRAFT', '200.00', '2026-10-13');
        $late = $this->payment($invoice, 'PAY_APPLIED', '100.00', '2026-11-05');

        $payments = collect($this->report("/invoices/{$invoice->id}/payments")->assertOk()->json('data'))->keyBy('id');

        $this->assertSame([$late->id, $draft->id, $counted->id], $payments->keys()->all());
        $this->assertSame([false, false, true], $payments->pluck('counts_toward_paid')->all());
        $this->assertSame('PAY_APPLIED', $payments[$counted->id]['status']['code']);
    }

    public function test_it_sorts_and_filters_by_the_calculated_columns(): void
    {
        $paid = $this->invoice($this->seller, 'INV_ISSUED', '900.00', '2026-10-10');
        $this->payment($paid, 'PAY_APPLIED', '900.00', '2026-10-11');
        $pending = $this->invoice($this->other, 'INV_ISSUED', '400.00', '2026-10-12');
        $payment = $this->payment($pending, 'PAY_DRAFT', '25.00', '2026-10-13', 'USD', '18.500000');

        $this->report('/invoices', ['sort' => '-balance'])
            ->assertOk()
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.1.id', $paid->id);
        $this->report('/invoices', ['filter' => ['paid_amount' => '900']])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $paid->id);
        // The draft payment is listed but not counted.
        $this->report('/invoices', ['filter' => ['payments_count' => '0', 'user_id' => (string) $this->other->id]])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id);
        $this->report('/payments', ['sort' => 'amount_mxn'])->assertOk()->assertJsonPath('data.0.id', $payment->id);
        $this->report('/payments', ['filter' => ['amount_mxn' => '462.5']])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $payment->id);
        $this->report('/payments', ['filter' => ['reference' => 'REF-'.$payment->id]])->assertOk()->assertJsonCount(1, 'data');
        $this->report('/payments', ['filter' => ['invoice_id' => (string) $paid->id]])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_id', $paid->id);
        $this->report('/invoices', ['filter' => ['unknown' => 'x']])->assertUnprocessable();
        $this->report('/payments', ['filter' => ['unknown' => 'x']])->assertUnprocessable();
    }

    public function test_it_requires_the_permission_and_a_valid_period(): void
    {
        $invoice = $this->invoice($this->other, 'INV_ISSUED', '100.00', '2026-10-10');

        foreach (['/summary', '/invoices', '/payments', "/invoices/{$invoice->id}/payments"] as $endpoint) {
            $this->report($endpoint, [], $this->other)->assertForbidden();
            $this->api()->getJson("/api/reports/sales{$endpoint}")->assertUnprocessable()->assertJsonValidationErrors(['date_from', 'date_to']);
        }

        $this->report('/invoices', ['date_from' => '2026-10-31', 'date_to' => '2026-10-01'])->assertUnprocessable();
    }

    private function sale(User $seller): Sale
    {
        return $this->createSale($seller);
    }

    private function quote(Sale $sale, string $createdAt): Quote
    {
        return $this->insert(new Quote, [
            'slug' => $this->nextFolio('QT'),
            'sale_id' => $sale->id,
            'contact_id' => $sale->contact_id,
            'expiration_date' => '2026-12-31',
            'status_id' => $this->statusId('QT_ACCEPTED'),
            'currency_id' => $this->currencyId('MXN'),
            'exchange_rate' => 1,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function invoice(
        User $seller,
        string $status,
        string $total,
        string $invoiceDate,
        string $currency = 'MXN',
        string $rate = '1',
        string $createdAt = '2026-08-01 10:00:00',
        ?Sale $sale = null,
        ?Quote $quote = null,
    ): Invoice {
        $sale ??= $this->sale($seller);

        return $this->insert(new Invoice, [
            'slug' => $this->nextFolio('IN'),
            'sale_id' => $sale->id,
            'contact_id' => $sale->contact_id,
            'quote_id' => $quote?->id,
            'invoice_date' => $invoiceDate,
            'due_date' => '2026-12-31',
            'status_id' => $this->statusId($status),
            'currency_id' => $this->currencyId($currency),
            'exchange_rate' => $rate,
            'subtotal' => $total,
            'tax' => '0.00',
            'total' => $total,
            'created_by' => $this->admin->id,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function payment(
        ?Invoice $invoice,
        string $status,
        string $amount,
        string $paymentDate,
        string $currency = 'MXN',
        string $rate = '1',
    ): Payment {
        $payment = $this->insert(new Payment, [
            'slug' => $this->nextFolio('PY'),
            'invoice_id' => $invoice?->id,
            'contact_id' => $invoice?->contact_id ?? $this->sale($this->admin)->contact_id,
            'sale_id' => $invoice?->sale_id,
            'status_id' => $this->statusId($status),
            'payment_date' => $paymentDate,
            'amount' => $amount,
            'currency_id' => $this->currencyId($currency),
            'exchange_rate' => $rate,
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'created_by' => $this->admin->id,
            'created_at' => '2026-08-01 10:00:00',
        ]);

        return $this->insert($payment, ['reference' => 'REF-'.$payment->id]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    private function rows(string $endpoint, array $query = []): array
    {
        return collect($this->report($endpoint, $query)->assertOk()->json('data'))->keyBy('id')->all();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function report(string $endpoint, array $query = [], ?User $user = null): TestResponse
    {
        $query = ['date_from' => '2026-10-01', 'date_to' => '2026-10-31', ...$query];

        return $this->api($user)->getJson("/api/reports/sales{$endpoint}?".http_build_query($query));
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
