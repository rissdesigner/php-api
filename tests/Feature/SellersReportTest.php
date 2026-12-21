<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Company;
use App\Models\Contact;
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

class SellersReportTest extends TestCase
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
        $this->grantPermission($this->seller, 'GET_REPORT_SELLERS');
    }

    public function test_it_counts_the_records_of_the_period_for_the_user_responsible_for_them(): void
    {
        $this->periodRecords();

        $row = $this->rows('')[$this->seller->id];

        // The drafts of each kind are left out.
        $this->assertSame(
            [1, 1, 1, 1, 2, 1, 'MXN', '1000.00', '300.00'],
            [$row['contacts_count'], $row['opportunities_count'], $row['events_count'], $row['quotes_count'],
                $row['invoices_count'], $row['payments_count'], $row['currency'], $row['invoiced_amount'], $row['paid_amount']]
        );
        $this->assertSame($this->seller->login, $row['login']);
        $this->assertNull($row['deleted_at']);

        // The opportunity the seller created for another user counts for that user.
        $other = $this->rows('')[$this->other->id];

        $this->assertSame(
            [0, 1, 0, 0, 0, 0, '0.00'],
            [$other['contacts_count'], $other['opportunities_count'], $other['events_count'], $other['quotes_count'],
                $other['invoices_count'], $other['payments_count'], $other['invoiced_amount']]
        );
    }

    public function test_every_active_user_is_a_row_and_a_deleted_one_only_with_records(): void
    {
        $gone = User::factory()->create(['name' => 'Gone']);
        $this->createOpportunity($gone, 'OPP_PROSPECTING', '2026-10-05 10:00:00');
        $gone->delete();
        $idle = User::factory()->create(['name' => 'Idle']);
        $idle->delete();

        $rows = $this->rows('');

        foreach ([$this->admin, $this->seller, $this->other, $gone] as $user) {
            $this->assertArrayHasKey($user->id, $rows, $user->name);
        }

        $this->assertArrayNotHasKey($idle->id, $rows);
        $this->assertNotNull($rows[$gone->id]['deleted_at']);
        // Their only record is a prospecting (draft) opportunity: not counted, but the row stays so the
        // detail can list it.
        $this->assertSame(0, $rows[$gone->id]['opportunities_count']);
        $this->report("/{$gone->id}/opportunities")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_the_amounts_are_in_mxn_and_the_cards_add_up_the_rows(): void
    {
        $usd = $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-05', 'USD', '18.500000');
        $this->payment($usd, 'PAY_APPLIED', '925.00', '2026-10-10');
        // Collected adds the applied payments dated in the period, whatever the date of their invoice.
        $this->payment($usd, 'PAY_APPLIED', '500.00', '2026-11-03');
        $previous = $this->invoice($this->other, 'INV_ISSUED', '400.00', '2026-09-20');
        $this->payment($previous, 'PAY_APPLIED', '400.00', '2026-10-05');
        $this->invoice($this->other, 'INV_ISSUED', '700.00', '2026-10-13');
        $this->invoice($this->other, 'INV_CANCELLED', '300.00', '2026-10-14');
        $paid = $this->invoice($this->other, 'INV_PAID', '250.00', '2026-10-15');
        $this->payment($paid, 'PAY_APPLIED', '250.00', '2026-10-16');
        // Left out here and in the sales report alike.
        $this->invoice($this->other, 'INV_DRAFT', '999.00', '2026-10-16');
        $this->createOpportunity($this->other, 'OPP_PROPOSAL', '2026-10-20 10:00:00');

        $rows = $this->rows('');
        $summary = $this->report('/summary')->assertOk()->json('data');
        $sales = $this->api()->getJson('/api/reports/sales/summary?date_from=2026-10-01&date_to=2026-10-31')->assertOk()->json('data');

        $this->assertSame(['1850.00', '925.00'], [$rows[$this->seller->id]['invoiced_amount'], $rows[$this->seller->id]['paid_amount']]);
        $this->assertSame(
            ['950.00', '650.00', 3, 2],
            [$rows[$this->other->id]['invoiced_amount'], $rows[$this->other->id]['paid_amount'],
                $rows[$this->other->id]['invoices_count'], $rows[$this->other->id]['payments_count']]
        );
        $this->assertSame(
            ['currency' => 'MXN', 'contacts' => 0, 'opportunities' => 1, 'events' => 0, 'quotes' => 0, 'invoices' => 4, 'payments' => 3, 'invoiced_amount' => '2800.00', 'paid_amount' => '1575.00'],
            $summary
        );
        $this->assertSame(
            [$sales['invoices'], $sales['payments'], $sales['invoiced_amount'], $sales['collected_amount']],
            [$summary['invoices'], $summary['payments'], $summary['invoiced_amount'], $summary['paid_amount']]
        );

        foreach ($sales['sellers'] as $chart) {
            $this->assertSame($chart['invoiced_amount'], $rows[$chart['user_id']]['invoiced_amount']);
        }
    }

    public function test_a_payment_keeps_the_seller_of_its_deleted_sale_so_the_cards_match_the_sales_report(): void
    {
        $invoice = $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-09-20');
        $this->payment($invoice, 'PAY_APPLIED', '50.00', '2026-10-10');
        Sale::query()->findOrFail($invoice->sale_id)->delete();

        $summary = $this->report('/summary')->assertOk()->json('data');
        $sales = $this->api()->getJson('/api/reports/sales/summary?date_from=2026-10-01&date_to=2026-10-31')->assertOk()->json('data');

        $this->assertSame(['50.00', 1], [$sales['collected_amount'], $sales['payments']]);
        $this->assertSame([$sales['collected_amount'], $sales['payments']], [$summary['paid_amount'], $summary['payments']]);
        $this->assertSame('50.00', $this->rows('')[$this->seller->id]['paid_amount']);
        $payment = $this->report("/{$this->seller->id}/payments")->assertOk()->json('data.0');
        $this->assertSame([$this->seller->id, 'Seller'], [$payment['user_id'], $payment['user_name']]);
    }

    public function test_a_payment_without_an_invoice_counts_for_the_owner_of_its_contact(): void
    {
        $contact = $this->contact($this->seller, '2026-09-01 10:00:00');
        $byAdmin = $this->paymentWithoutInvoice($contact, '75.00', $this->admin);
        $bySeller = $this->paymentWithoutInvoice($contact, '25.00', $this->seller);

        $summary = $this->report('/summary')->assertOk()->json('data');
        $sales = $this->api()->getJson('/api/reports/sales/summary?date_from=2026-10-01&date_to=2026-10-31')->assertOk()->json('data');
        $detail = $this->report("/{$this->seller->id}/payments")->assertOk()->json('data');

        $this->assertSame(['100.00', 2], [$sales['collected_amount'], $sales['payments']]);
        $this->assertSame([$sales['collected_amount'], $sales['payments']], [$summary['paid_amount'], $summary['payments']]);
        $this->assertEqualsCanonicalizing([$byAdmin->id, $bySeller->id], array_column($detail, 'id'));
        $this->assertSame([$this->seller->id, 'Seller'], [$detail[0]['user_id'], $detail[0]['user_name']]);

        // Without a sale, GET /payments only shows a payment to whoever created it, and so does the report.
        $this->report('/summary', [], $this->seller)->assertOk()->assertJsonPath('data.paid_amount', '25.00');
        $this->assertSame(
            [$bySeller->id],
            array_column($this->report("/{$this->seller->id}/payments", [], $this->seller)->assertOk()->json('data'), 'id')
        );
    }

    public function test_non_admin_users_only_get_the_records_they_can_see_in_their_lists(): void
    {
        // The seller still owns the opportunity, but its sale moved to another user and someone else created
        // it, so GET /opportunities no longer shows it to the seller.
        $hidden = $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-05 10:00:00');
        Sale::query()->whereKey($hidden->sale_id)->update(['user_id' => $this->other->id]);
        $visible = $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-06 10:00:00');

        $this->report('', [], $this->seller)->assertOk()->assertJsonPath('data.0.opportunities_count', 1);
        $this->report('/summary', [], $this->seller)->assertOk()->assertJsonPath('data.opportunities', 1);
        $this->assertSame(
            [$visible->id],
            array_column($this->report("/{$this->seller->id}/opportunities", [], $this->seller)->assertOk()->json('data'), 'id')
        );
        $this->assertSame(2, $this->rows('')[$this->seller->id]['opportunities_count']);
    }

    public function test_the_amount_filters_match_the_users_without_records(): void
    {
        // Not ending in 0.00: the filter matches part of the amount.
        $this->invoice($this->seller, 'INV_ISSUED', '125.50', '2026-10-10');

        $this->assertEqualsCanonicalizing(
            [$this->admin->id, $this->other->id],
            array_keys($this->rows('', ['filter' => ['invoiced_amount' => '0.00']]))
        );
        $this->assertCount(3, $this->rows('', ['filter' => ['paid_amount' => '0.00']]));
    }

    public function test_non_admin_users_only_get_their_own_row(): void
    {
        $this->invoice($this->seller, 'INV_ISSUED', '100.00', '2026-10-10');
        $this->invoice($this->other, 'INV_ISSUED', '900.00', '2026-10-12');

        $this->report('', [], $this->seller)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->seller->id);
        $this->report('/summary', [], $this->seller)->assertOk()->assertJsonPath('data.invoices', 1)->assertJsonPath('data.invoiced_amount', '100.00');
        $this->report("/{$this->seller->id}/invoices", [], $this->seller)->assertOk()->assertJsonCount(1, 'data');
        $this->report("/{$this->other->id}/invoices", [], $this->seller)->assertNotFound();
    }

    public function test_each_list_of_the_detail_has_the_records_of_the_row_and_its_drafts(): void
    {
        $records = $this->periodRecords();
        $drafts = $records['drafts'];
        $list = fn (string $records): array => $this->report("/{$this->seller->id}/{$records}")->assertOk()->json('data');
        $ids = fn (string $records): array => array_column($list($records), 'id');

        $this->assertEqualsCanonicalizing([$records['contact']->id, $drafts['contacts']], $ids('contacts'));
        $this->assertEqualsCanonicalizing([$records['opportunity']->id, $drafts['opportunities']], $ids('opportunities'));
        $this->assertEqualsCanonicalizing([$records['event']->id, $drafts['events']], $ids('events'));
        $this->assertEqualsCanonicalizing([$records['quote']->id, $drafts['quotes']], $ids('quotes'));
        $this->assertEqualsCanonicalizing([$records['invoice']->id, $records['cancelled']->id, $drafts['invoices']], $ids('invoices'));
        $this->assertEqualsCanonicalizing([$records['payment']->id, $drafts['payments']], $ids('payments'));

        $invoice = collect($list('invoices'))->firstWhere('id', $records['invoice']->id);
        $quote = collect($list('quotes'))->firstWhere('id', $records['quote']->id);

        $this->assertSame([$this->seller->id, '700.00'], [$invoice['user_id'], $invoice['balance']]);
        $this->assertSame($this->seller->id, $list('payments')[0]['user_id']);
        $this->assertSame($this->seller->id, $list('contacts')[0]['user_id']);
        // The join with sales must not overwrite the quote's own columns.
        $this->assertSame([$records['quote']->slug, $records['quote']->sale_id], [$quote['slug'], $quote['sale_id']]);
        $this->assertSame($this->seller->id, $quote['sale']['user']['id']);
        $this->report("/{$this->other->id}/invoices")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_each_list_of_the_detail_is_paginated_newest_first(): void
    {
        $records = $this->periodRecords();

        $first = $this->report("/{$this->seller->id}/invoices", ['per_page' => 2])
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
        $second = $this->report("/{$this->seller->id}/invoices", ['per_page' => 2, 'page' => 2])->assertOk()->assertJsonCount(1, 'data');

        $this->assertSame([$records['drafts']['invoices'], $records['cancelled']->id], array_column($first->json('data'), 'id'));
        $this->assertSame($records['invoice']->id, $second->json('data.0.id'));
        $this->report("/{$this->seller->id}/invoices", ['per_page' => 1001])->assertUnprocessable();
    }

    public function test_it_sorts_and_filters_by_the_user_and_calculated_columns(): void
    {
        $company = Company::query()->create(['slug' => 'CO-T', 'name' => 'Test company']);
        $this->seller->forceFill(['company_id' => $company->id])->save();
        $this->invoice($this->seller, 'INV_ISSUED', '900.00', '2026-10-10');
        $this->invoice($this->other, 'INV_ISSUED', '200.00', '2026-10-11');
        $this->invoice($this->other, 'INV_ISSUED', '100.00', '2026-10-12');
        $this->createOpportunity($this->other, 'OPP_PROPOSAL', '2026-10-05 10:00:00');
        $this->contact($this->other, '2026-10-06 10:00:00');

        $this->assertSame([$this->seller->id, $this->other->id], array_slice(array_keys($this->rows('')), 0, 2));
        $this->assertSame($this->other->id, array_key_first($this->rows('', ['sort' => '-contacts_count'])));
        $this->assertSame([$this->other->id, $this->seller->id], array_slice(array_keys($this->rows('', ['sort' => '-invoices_count'])), 0, 2));
        $this->assertSame($this->other->id, array_key_first($this->rows('', ['sort' => '-opportunities_count'])));
        $this->assertSame($this->admin->id, array_key_first($this->rows('', ['sort' => 'name'])));

        foreach ([
            ['invoiced_amount' => '900'],
            ['login' => $this->seller->login],
            ['name' => 'Sell'],
            ['company_id' => (string) $company->id],
        ] as $filter) {
            $this->assertSame([$this->seller->id], array_keys($this->rows('', ['filter' => $filter])), json_encode($filter));
        }

        $this->assertSame([$this->other->id], array_keys($this->rows('', ['filter' => ['invoices_count' => '2']])));
        $this->assertSame([$this->other->id], array_keys($this->rows('', ['filter' => ['contacts_count' => '1']])));
        $this->report('', ['filter' => ['unknown' => 'x']])->assertUnprocessable();
        $this->report('', ['sort' => 'role'])->assertUnprocessable();
    }

    public function test_it_requires_the_permission_and_valid_dates(): void
    {
        foreach (['', '/summary', "/{$this->other->id}/invoices"] as $endpoint) {
            $this->report($endpoint, [], $this->other)->assertForbidden();
            $this->api()->getJson("/api/reports/sellers{$endpoint}")->assertUnprocessable()->assertJsonValidationErrors(['date_from', 'date_to']);
        }

        $this->report('', ['date_from' => '2026-10-31', 'date_to' => '2026-10-01'])->assertUnprocessable();
        $this->report('/999999/invoices')->assertNotFound();
        $this->report("/{$this->seller->id}/users")->assertNotFound();
    }

    /**
     * The seller's records of October, each kind with a record of another month or another seller that
     * must not count, and a draft (keyed by list in `drafts`) that the detail lists but the row does not count.
     *
     * @return array{contact: Contact, opportunity: Opportunity, event: Event, quote: Quote, invoice: Invoice, cancelled: Invoice, payment: Payment, drafts: array<string, int>}
     */
    private function periodRecords(): array
    {
        // Created by someone else, but the seller is responsible for it; a deleted contact does not count.
        $contact = $this->contact($this->seller, '2026-10-02 10:00:00');
        $contact->forceFill(['created_by' => $this->other->id])->save();
        $this->contact($this->seller, '2026-09-30 10:00:00');
        $this->contact($this->seller, '2026-10-03 10:00:00')->delete();

        // Created by someone else, but the seller is responsible for it.
        $opportunity = $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-10-05 10:00:00');
        $opportunity->forceFill(['created_by' => $this->other->id])->save();
        $this->createOpportunity($this->seller, 'OPP_PROPOSAL', '2026-09-30 10:00:00');
        $this->createOpportunity($this->other, 'OPP_PROPOSAL', '2026-10-06 10:00:00')
            ->forceFill(['created_by' => $this->seller->id])
            ->save();

        $event = $this->event($this->seller, '2026-10-10 10:00:00');
        $this->event($this->seller, '2026-11-01 10:00:00');

        $quote = $this->quote($this->createSale($this->seller), '2026-10-03 10:00:00');
        $deletedSale = $this->createSale($this->seller);
        $this->quote($deletedSale, '2026-10-04 10:00:00');
        $deletedSale->delete();

        $invoice = $this->invoice($this->seller, 'INV_ISSUED', '1000.00', '2026-10-10');
        $cancelled = $this->invoice($this->seller, 'INV_CANCELLED', '500.00', '2026-10-11');
        $this->invoice($this->seller, 'INV_ISSUED', '900.00', '2026-09-30');
        $payment = $this->payment($invoice, 'PAY_APPLIED', '300.00', '2026-10-12');
        $this->payment($invoice, 'PAY_APPLIED', '100.00', '2026-11-02');

        $drafts = [
            'contacts' => $this->contact($this->seller, '2026-10-04 10:00:00', 'CN_NEW')->id,
            'opportunities' => $this->createOpportunity($this->seller, 'OPP_PROSPECTING', '2026-10-07 10:00:00')->id,
            'events' => $this->event($this->seller, '2026-10-11 10:00:00', 'EV_PENDING')->id,
            'quotes' => $this->quote($this->createSale($this->seller), '2026-10-05 10:00:00', 'QT_DRAFT')->id,
            'invoices' => $this->invoice($this->seller, 'INV_DRAFT', '400.00', '2026-10-12')->id,
            'payments' => $this->payment($invoice, 'PAY_DRAFT', '200.00', '2026-10-13')->id,
        ];

        return compact('contact', 'opportunity', 'event', 'quote', 'invoice', 'cancelled', 'payment', 'drafts');
    }

    private function contact(User $owner, string $createdAt, string $status = 'CN_CONTACTED'): Contact
    {
        return Contact::factory()->create(['user_id' => $owner->id, 'status_id' => $this->statusId($status), 'created_at' => $createdAt]);
    }

    private function quote(Sale $sale, string $createdAt, string $status = 'QT_SENT'): Quote
    {
        return $this->insert(new Quote, [
            'slug' => $this->nextFolio('QT'),
            'sale_id' => $sale->id,
            'contact_id' => $sale->contact_id,
            'expiration_date' => '2026-12-31',
            'status_id' => $this->statusId($status),
            'currency_id' => $this->currencyId('MXN'),
            'exchange_rate' => 1,
            'created_by' => $this->admin->id,
            'created_at' => $createdAt,
        ]);
    }

    private function invoice(
        User $seller,
        string $status,
        string $total,
        string $invoiceDate,
        string $currency = 'MXN',
        string $rate = '1',
    ): Invoice {
        $sale = $this->createSale($seller);

        return $this->insert(new Invoice, [
            'slug' => $this->nextFolio('IN'),
            'sale_id' => $sale->id,
            'contact_id' => $sale->contact_id,
            'invoice_date' => $invoiceDate,
            'due_date' => '2026-12-31',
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

    private function paymentWithoutInvoice(Contact $contact, string $amount, User $createdBy): Payment
    {
        return $this->insert(new Payment, [
            'slug' => $this->nextFolio('PY'),
            'contact_id' => $contact->id,
            'status_id' => $this->statusId('PAY_APPLIED'),
            'payment_date' => '2026-10-10',
            'amount' => $amount,
            'currency_id' => $this->currencyId('MXN'),
            'exchange_rate' => '1',
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'created_by' => $createdBy->id,
            'created_at' => '2026-10-10 10:00:00',
        ]);
    }

    private function event(User $seller, string $createdAt, string $status = 'EV_COMPLETED'): Event
    {
        $sale = $this->createSale($seller);

        return $this->insert(new Event, [
            'slug' => $this->nextFolio('EV'),
            'contact_id' => $sale->contact_id,
            'sale_id' => $sale->id,
            'name' => 'Call',
            'event_type_id' => EventType::query()->value('id'),
            'status_id' => $this->statusId($status),
            'start_at' => '2026-10-20 10:00:00',
            'user_id' => $seller->id,
            'created_by' => $this->admin->id,
            'created_at' => $createdAt,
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
        $query = ['date_from' => '2026-10-01', 'date_to' => '2026-10-31', ...$query];

        return $this->api($user)->getJson("/api/reports/sellers{$endpoint}?".http_build_query($query));
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
