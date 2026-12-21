<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Country;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsSalesGoalRecords;
use Tests\TestCase;

class AccountsReceivableReportTest extends TestCase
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
        $this->grantPermission($this->seller, 'GET_REPORT_ACCOUNTS_RECEIVABLE');
    }

    public function test_it_lists_the_customers_with_invoices_of_the_period_unpaid_at_its_end(): void
    {
        $pending = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-10');
        $this->payment($pending, 'PAY_APPLIED', '300.00', '2026-10-12');
        $this->payment($pending, 'PAY_DRAFT', '200.00', '2026-10-13');
        $paidLater = $this->invoice($this->seller, 'INV_PAID', '500.00', '2026-10-11');
        $this->payment($paidLater, 'PAY_APPLIED', '500.00', '2026-11-05');
        $settled = $this->invoice($this->seller, 'INV_PAID', '400.00', '2026-10-12');
        $this->payment($settled, 'PAY_APPLIED', '400.00', '2026-10-20');
        $this->invoice($this->seller, 'INV_CANCELLED', '800.00', '2026-10-13');
        $this->invoice($this->seller, 'INV_ISSUED', '900.00', '2026-09-30');

        $rows = $this->rows('');

        $this->assertSame([$pending->contact_id, $paidLater->contact_id], array_keys($rows));
        $this->assertSame(
            ['MXN', '1000.00', '300.00', '700.00', 1, '2026-10-10'],
            [$rows[$pending->contact_id]['currency'], $rows[$pending->contact_id]['total'], $rows[$pending->contact_id]['paid_amount'],
                $rows[$pending->contact_id]['balance'], $rows[$pending->contact_id]['invoices_count'], $rows[$pending->contact_id]['invoice_date']]
        );
        $this->assertSame(['0.00', '500.00'], [$rows[$paidLater->contact_id]['paid_amount'], $rows[$paidLater->contact_id]['balance']]);
        $this->assertSame($pending->contact->name, $rows[$pending->contact_id]['name']);
        $this->assertSame($this->seller->id, $rows[$pending->contact_id]['user_id']);
        $this->assertArrayHasKey('can_delete', $rows[$pending->contact_id]);
        $this->assertSame(0, $rows[$pending->contact_id]['summary']['phones']);
        $this->assertNull($rows[$pending->contact_id]['deleted_at']);
    }

    public function test_a_deleted_customer_who_still_owes_stays_marked_as_deleted(): void
    {
        $pending = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-10');
        $pending->contact->delete();

        $row = $this->rows('')[$pending->contact_id];

        $this->assertNotNull($row['deleted_at']);
        $this->assertSame('1000.00', $row['balance']);
        $this->report("/{$pending->contact_id}")->assertOk()->assertJsonPath('data.invoices.0.id', $pending->id);
    }

    public function test_a_customer_with_several_invoices_is_one_row_in_mxn(): void
    {
        $contact = $this->contact();
        $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-20', dueDate: '2026-11-20', contact: $contact);
        $usd = $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-05', 'USD', '18.500000', '2026-10-20', $contact);
        $this->payment($usd, 'PAY_APPLIED', '925.00', '2026-10-10');

        $row = $this->rows('')[$contact->id];

        $this->assertSame(
            ['2850.00', '925.00', '1925.00', '925.00', 2, '2026-10-05', '2026-10-20'],
            [$row['total'], $row['paid_amount'], $row['balance'], $row['overdue_amount'], $row['invoices_count'], $row['invoice_date'], $row['due_date']]
        );
        $this->assertSame('0.00', $this->rows('', ['as_of' => '2026-10-15'])[$contact->id]['overdue_amount']);
        $this->report('/summary')
            ->assertOk()
            ->assertJsonPath('data', ['currency' => 'MXN', 'balance' => '1925.00', 'overdue_amount' => '925.00', 'customers' => 1, 'invoices' => 2]);

        $detail = $this->report("/{$contact->id}")->assertOk()->json('data.invoices');

        $this->assertSame([$usd->id, 'USD', '50.00', '50.00'], [$detail[0]['id'], $detail[0]['currency']['slug'], $detail[0]['paid_amount'], $detail[0]['balance']]);
    }

    public function test_the_cards_add_up_the_rows_and_match_the_sales_report(): void
    {
        $first = $this->invoice($this->seller, 'INV_ISSUED', '1160.00', '2026-10-10', 'USD', '18.500000', '2026-10-15');
        $this->payment($first, 'PAY_APPLIED', '500.00', '2026-10-12');
        $this->invoice($this->other, 'INV_ISSUED', '700.00', '2026-10-13');
        $this->invoice($this->other, 'INV_CANCELLED', '300.00', '2026-10-14');
        $paid = $this->invoice($this->other, 'INV_PAID', '250.00', '2026-10-15');
        $this->payment($paid, 'PAY_APPLIED', '250.00', '2026-10-16');

        $rows = collect($this->rows(''));
        $summary = $this->report('/summary')->assertOk()->json('data');
        $sales = $this->api()->getJson('/api/reports/sales/summary?date_from=2026-10-01&date_to=2026-10-31')->assertOk()->json('data');

        $this->assertSame(2, $summary['customers']);
        $this->assertSame(number_format($rows->sum(fn (array $row) => (float) $row['balance']), 2, '.', ''), $summary['balance']);
        $this->assertSame(number_format($rows->sum(fn (array $row) => (float) $row['overdue_amount']), 2, '.', ''), $summary['overdue_amount']);
        $this->assertSame($sales['balance'], $summary['balance']);
    }

    public function test_paid_and_overdue_are_both_measured_at_as_of(): void
    {
        $partial = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-05', dueDate: '2026-10-20');
        $this->payment($partial, 'PAY_APPLIED', '400.00', '2026-10-25');
        $settledLater = $this->invoice($this->seller, 'INV_PAID', '500.00', '2026-10-06', dueDate: '2026-10-10');
        $this->payment($settledLater, 'PAY_APPLIED', '500.00', '2026-11-05');
        $figures = fn (array $row): array => [$row['paid_amount'], $row['balance'], $row['overdue_amount']];

        $before = $this->rows('', ['as_of' => '2026-10-22']);

        $this->assertSame(['0.00', '1000.00', '1000.00'], $figures($before[$partial->contact_id]));
        $this->assertSame(['0.00', '500.00', '500.00'], $figures($before[$settledLater->contact_id]));

        $end = $this->rows('');

        $this->assertSame(['400.00', '600.00', '600.00'], $figures($end[$partial->contact_id]));
        $this->assertSame(['0.00', '500.00', '500.00'], $figures($end[$settledLater->contact_id]));

        // Past the period end, a later payment settles the invoice: it no longer shows as owed or overdue.
        $after = $this->rows('', ['as_of' => '2026-11-10']);

        $this->assertSame([$partial->contact_id], array_keys($after));
        $this->report('/summary', ['as_of' => '2026-11-10'])->assertOk()->assertJsonPath('data.overdue_amount', '600.00');
        $this->report("/{$settledLater->contact_id}", ['as_of' => '2026-11-10'])->assertNotFound();
        $this->report("/{$partial->contact_id}", ['as_of' => '2026-10-22'])->assertOk()->assertJsonPath('data.invoices.0.paid_amount', '0.00');
    }

    public function test_draft_invoices_are_left_out_of_the_rows_and_cards_but_listed_in_the_detail(): void
    {
        $contact = $this->contact();
        $issued = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-10', contact: $contact);
        $draft = $this->invoice($this->seller, 'INV_DRAFT', '300.00', '2026-10-11', dueDate: '2026-10-15', contact: $contact);
        $onlyDraft = $this->invoice($this->seller, 'INV_DRAFT', '200.00', '2026-10-12');

        $rows = $this->rows('');

        $this->assertSame([$contact->id], array_keys($rows));
        $this->assertSame(['1000.00', '0.00', 1, '2026-12-31'], [$rows[$contact->id]['balance'], $rows[$contact->id]['overdue_amount'],
            $rows[$contact->id]['invoices_count'], $rows[$contact->id]['due_date']]);
        $this->report('/summary')
            ->assertOk()
            ->assertJsonPath('data', ['currency' => 'MXN', 'balance' => '1000.00', 'overdue_amount' => '0.00', 'customers' => 1, 'invoices' => 1]);
        $this->assertSame(
            '1000.00',
            $this->api()->getJson('/api/reports/sales/summary?date_from=2026-10-01&date_to=2026-10-31')->assertOk()->json('data.balance')
        );
        $this->assertSame([$draft->id, $issued->id], array_column($this->report("/{$contact->id}")->assertOk()->json('data.invoices'), 'id'));
        $this->report("/{$onlyDraft->contact_id}")->assertOk()->assertJsonCount(1, 'data.invoices');
    }

    public function test_non_admin_users_only_get_the_customers_of_their_own_sales(): void
    {
        $own = $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-10');
        $foreign = $this->invoice($this->other, 'INV_ISSUED', '900.00', '2026-10-12');

        $this->report('', [], $this->seller)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->contact_id);
        $this->report('/summary', [], $this->seller)->assertOk()->assertJsonPath('data.balance', '100.00');
        $this->report("/{$own->contact_id}", [], $this->seller)->assertOk();
        $this->report("/{$foreign->contact_id}", [], $this->seller)->assertNotFound();
    }

    public function test_non_admin_users_only_get_the_customers_and_documents_they_can_see(): void
    {
        // The sale is the seller's, but the customer belongs to another user: GET /contacts hides it.
        $hidden = $this->invoice($this->seller, 'INV_ISSUED', '900.00', '2026-10-12', contact: $this->contact(['user_id' => $this->other->id]));
        $own = $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-10');
        $contact = Contact::query()->findOrFail($own->contact_id);
        $ownEvent = $this->event($contact, sale: $own->sale);
        $this->event($contact, sale: $own->sale)->forceFill(['user_id' => $this->other->id])->save();

        $this->report('', [], $this->seller)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->contact_id);
        $this->report('/summary', [], $this->seller)->assertOk()
            ->assertJsonPath('data.balance', '100.00')
            ->assertJsonPath('data.customers', 1);
        $this->report("/{$hidden->contact_id}", [], $this->seller)->assertNotFound();
        $this->assertSame([$ownEvent->id], array_column($this->report("/{$own->contact_id}", [], $this->seller)->assertOk()->json('data.events'), 'id'));

        $this->assertCount(2, $this->rows(''));
        $this->report("/{$own->contact_id}")->assertOk()->assertJsonCount(2, 'data.events');
    }

    public function test_the_overdue_amount_is_rounded_like_the_balance(): void
    {
        // 1712.3449 invoiced and 100.0051 paid in MXN: rounding each sum gives 1612.33, rounding the
        // difference would give 1612.34, more than the balance.
        $invoice = $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-05', 'USD', '17.123449', '2026-10-20');
        $this->payment($invoice, 'PAY_APPLIED', '5.00', '2026-10-10')
            ->forceFill(['currency_id' => $this->currencyId('USD'), 'exchange_rate' => '20.001020'])
            ->save();

        $row = $this->rows('')[$invoice->contact_id];

        $this->assertSame(['1612.33', '1612.33'], [$row['balance'], $row['overdue_amount']]);
    }

    public function test_the_detail_lists_the_pending_invoices_and_the_documents_of_their_sales(): void
    {
        $contact = $this->contact();
        $opportunity = $this->createOpportunity($this->seller, 'OPP_WON', '2026-09-01 10:00:00', $contact);
        $sale = Sale::query()->findOrFail($opportunity->sale_id);
        $quote = $this->quote($sale);
        $pending = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-10', sale: $sale);
        $this->invoice($this->seller, 'INV_CANCELLED', '1000.00', '2026-10-09', sale: $sale);
        $saleEvent = $this->event($contact, sale: $sale);
        $opportunityEvent = $this->event($contact, opportunity: $opportunity);
        $this->event($contact);
        $otherSale = $this->sale($this->seller, $contact);
        $this->quote($otherSale);
        $settled = $this->invoice($this->seller, 'INV_PAID', '200.00', '2026-10-11', sale: $otherSale);
        $this->payment($settled, 'PAY_APPLIED', '200.00', '2026-10-12');

        $detail = $this->report("/{$contact->id}")->assertOk()->json('data');

        $this->assertSame([$pending->id], array_column($detail['invoices'], 'id'));
        $this->assertSame([$quote->id], array_column($detail['quotes'], 'id'));
        $this->assertSame([$opportunity->id], array_column($detail['opportunities'], 'id'));
        $this->assertEqualsCanonicalizing([$saleEvent->id, $opportunityEvent->id], array_column($detail['events'], 'id'));
        $this->assertSame(['1000.00', 0], [$detail['invoices'][0]['balance'], $detail['invoices'][0]['payments_count']]);
        $this->report("/{$contact->id}", ['date_from' => '2026-11-01', 'date_to' => '2026-11-30'])->assertNotFound();
    }

    public function test_it_sorts_and_filters_by_the_customer_and_calculated_columns(): void
    {
        $big = $this->contact(['score' => 5, 'user_id' => $this->other->id]);
        $small = $this->contact(['score' => 2]);
        $this->phone($big, '5512345678');
        $this->phone($small, '3311112222');
        $this->invoice($this->seller, 'INV_ISSUED', '900.00', '2026-10-10', contact: $big);
        $this->invoice($this->seller, 'INV_ISSUED', '200.00', '2026-10-11', contact: $small);
        $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-12', contact: $small);

        $this->assertSame([$big->id, $small->id], array_keys($this->rows('')));
        $this->assertSame([$small->id, $big->id], array_keys($this->rows('', ['sort' => '-invoices_count'])));
        $this->assertSame([$small->id, $big->id], array_keys($this->rows('', ['sort' => 'phone'])));
        $this->assertSame(1, $this->rows('', ['sort' => 'phone'])[$big->id]['summary']['phones']);

        foreach ([
            ['balance' => '900'],
            ['score' => '5'],
            ['user_id' => (string) $this->other->id],
            ['phone' => '551234'],
            ['invoices_count' => '1'],
        ] as $filter) {
            $this->assertSame([$big->id], array_keys($this->rows('', ['filter' => $filter])), json_encode($filter));
        }

        $this->report('', ['filter' => ['unknown' => 'x']])->assertUnprocessable();
        $this->report('', ['filter' => ['contact_origin_id' => '1']])->assertUnprocessable();
    }

    public function test_a_phone_of_a_deleted_country_does_not_sort_by_its_calling_code(): void
    {
        // GET /contacts shows no calling code for a deleted country, so it does not sort by one either.
        $gone = Country::factory()->create(['calling_code' => '1']);
        $gone->delete();
        $noCode = $this->contact();
        $withCode = $this->contact();
        $this->phone($noCode, '1111111111', $gone);
        $this->phone($withCode, '9999999999');
        $this->invoice($this->seller, 'INV_ISSUED', '50.00', '2026-10-10', contact: $noCode);
        $this->invoice($this->seller, 'INV_ISSUED', '60.00', '2026-10-11', contact: $withCode);

        $this->assertSame([$withCode->id, $noCode->id], array_keys($this->rows('', ['sort' => 'phone'])));
    }

    public function test_it_requires_the_permission_and_valid_dates(): void
    {
        $invoice = $this->invoice($this->other, 'INV_ISSUED', '100.00', '2026-10-10');

        foreach (['', '/summary', "/{$invoice->contact_id}"] as $endpoint) {
            $this->report($endpoint, [], $this->other)->assertForbidden();
            $this->api()->getJson("/api/reports/accounts-receivable{$endpoint}")->assertUnprocessable()->assertJsonValidationErrors(['date_from', 'date_to']);
        }

        foreach (['', '/summary', "/{$invoice->contact_id}"] as $endpoint) {
            $this->api()->getJson("/api/reports/accounts-receivable{$endpoint}?date_from=2026-10-01&date_to=2026-10-31")
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['as_of']);
        }

        $this->report('', ['date_from' => '2026-10-31', 'date_to' => '2026-10-01'])->assertUnprocessable();
        $this->report('/999999')->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function contact(array $attributes = []): Contact
    {
        return Contact::factory()->create(['user_id' => $this->seller->id, ...$attributes]);
    }

    private function sale(User $seller, ?Contact $contact = null): Sale
    {
        return $this->createSale($seller, $contact);
    }

    private function quote(Sale $sale): Quote
    {
        return $this->insert(new Quote, [
            'slug' => $this->nextFolio('QT'),
            'sale_id' => $sale->id,
            'contact_id' => $sale->contact_id,
            'expiration_date' => '2026-12-31',
            'status_id' => $this->statusId('QT_ACCEPTED'),
            'currency_id' => $this->currencyId('MXN'),
            'exchange_rate' => 1,
            'created_at' => '2026-09-05 10:00:00',
        ]);
    }

    private function invoice(
        User $seller,
        string $status,
        string $total,
        string $invoiceDate,
        string $currency = 'MXN',
        string $rate = '1',
        string $dueDate = '2026-12-31',
        ?Contact $contact = null,
        ?Sale $sale = null,
    ): Invoice {
        $sale ??= $this->sale($seller, $contact);

        return $this->insert(new Invoice, [
            'slug' => $this->nextFolio('IN'),
            'sale_id' => $sale->id,
            'contact_id' => $sale->contact_id,
            'invoice_date' => $invoiceDate,
            'due_date' => $dueDate,
            'status_id' => $this->statusId($status),
            'currency_id' => $this->currencyId($currency),
            'exchange_rate' => $rate,
            'subtotal' => $total,
            'tax' => '0.00',
            'total' => $total,
            'created_by' => $this->admin->id,
            'created_at' => '2026-08-01 10:00:00',
        ]);
    }

    private function payment(Invoice $invoice, string $status, string $amount, string $paymentDate): Payment
    {
        return $this->insert(new Payment, [
            'slug' => $this->nextFolio('PY'),
            'invoice_id' => $invoice->id,
            'contact_id' => $invoice->contact_id,
            'sale_id' => $invoice->sale_id,
            'status_id' => $this->statusId($status),
            'payment_date' => $paymentDate,
            'amount' => $amount,
            'currency_id' => $this->currencyId('MXN'),
            'exchange_rate' => '1',
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'created_by' => $this->admin->id,
            'created_at' => '2026-08-01 10:00:00',
        ]);
    }

    private function event(Contact $contact, ?Sale $sale = null, ?Opportunity $opportunity = null): Event
    {
        return $this->insert(new Event, [
            'slug' => $this->nextFolio('EV'),
            'contact_id' => $contact->id,
            'sale_id' => $sale?->id,
            'opportunity_id' => $opportunity?->id,
            'name' => 'Call',
            'event_type_id' => EventType::query()->value('id'),
            'status_id' => $this->statusId('EV_PENDING'),
            'start_at' => '2026-10-20 10:00:00',
            'user_id' => $this->seller->id,
            'created_at' => '2026-10-01 10:00:00',
        ]);
    }

    private function phone(Contact $contact, string $number, ?Country $country = null): void
    {
        ContactPhone::query()->create([
            'contact_id' => $contact->id,
            'country_id' => $country->id ?? Country::query()->value('id'),
            'phone' => $number,
            'type' => 'business',
            'main' => true,
        ]);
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
        $query = ['date_from' => '2026-10-01', 'date_to' => '2026-10-31', 'as_of' => '2026-10-31', ...$query];

        return $this->api($user)->getJson("/api/reports/accounts-receivable{$endpoint}?".http_build_query($query));
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
