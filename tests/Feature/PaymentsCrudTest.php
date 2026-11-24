<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PaymentsCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Contact $contact;

    private Currency $mxn;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->contact = Contact::factory()->create(['user_id' => $this->actor->id]);
        $this->mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $this->product = $this->createProduct();
    }

    public function test_routes_require_authentication(): void
    {
        $this->getJson('/api/payments')->assertUnauthorized();
        $this->postJson('/api/payment', [])->assertUnauthorized();
        $this->getJson('/api/payment/1')->assertUnauthorized();
        $this->putJson('/api/payment/1', [])->assertUnauthorized();
        $this->deleteJson('/api/payment/1')->assertUnauthorized();
        $this->getJson('/api/payment-methods')->assertUnauthorized();
    }

    public function test_user_without_permission_is_forbidden(): void
    {
        $viewer = User::factory()->create(['role' => 'user']);

        $this->api($viewer)->getJson('/api/payments')->assertForbidden();

        $this->grantPermission($viewer, 'GET_PAYMENTS');

        $this->api($viewer)->getJson('/api/payments')->assertOk();
        $this->api($viewer)->getJson('/api/payment-methods')->assertOk();
        $this->api($viewer)->postJson('/api/payment', [])->assertForbidden();
    }

    public function test_payment_methods_are_listed(): void
    {
        $this->api()->getJson('/api/payment-methods')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'slug', 'name', 'name_spanish']]]);
    }

    public function test_partial_payment_lowers_the_balance_without_changing_the_status(): void
    {
        $invoice = $this->createInvoice();

        $response = $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 500])->assertCreated();

        $response->assertJsonPath('data.contact_id', $this->contact->id)
            ->assertJsonPath('data.contact_name', $this->contact->name)
            ->assertJsonPath('data.invoice.slug', $invoice->slug)
            ->assertJsonPath('data.invoice.total', '1160.00')
            ->assertJsonPath('data.invoice.balance', '660.00')
            ->assertJsonPath('data.invoice.currency.slug', 'MXN')
            ->assertJsonPath('data.status.code', 'PAY_APPLIED')
            ->assertJsonPath('data.payment_date', now()->toDateString())
            ->assertJsonPath('data.amount', '500.00')
            ->assertJsonPath('data.exchange_rate', '1.000000')
            ->assertJsonPath('data.payment_method.slug', 'transfer')
            ->assertJsonPath('data.created_by_user.id', $this->actor->id);

        $this->assertSame('INV_ISSUED', $invoice->fresh()->status->code);
        $this->api()->getJson("/api/invoice/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.paid_amount', '500.00')
            ->assertJsonPath('data.balance', '660.00')
            ->assertJsonCount(1, 'data.payments');
    }

    public function test_payment_covering_the_balance_marks_the_invoice_as_paid(): void
    {
        $invoice = $this->createInvoice();

        $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 1160])->assertCreated();

        $this->assertSame('INV_PAID', $invoice->fresh()->status->code);
        $this->assertDatabaseHas('sale_logs', ['sale_id' => $invoice->sale_id, 'name' => 'Issued => Paid']);
    }

    public function test_overpayment_is_rejected(): void
    {
        $invoice = $this->createInvoice();
        $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 1000])->assertCreated();

        $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 200])
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'The amount exceeds the invoice balance (160.00 MXN).');

        $this->assertSame(1, $invoice->payments()->count());
        $this->assertSame('INV_ISSUED', $invoice->fresh()->status->code);
    }

    public function test_foreign_currency_payment_is_converted_to_the_invoice_currency(): void
    {
        $usd = Currency::query()->where('slug', 'USD')->firstOrFail();
        $invoice = $this->createInvoice();

        $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 40, 'currency_id' => $usd->id])
            ->assertCreated()
            ->assertJsonPath('data.exchange_rate', '17.500000')
            ->assertJsonPath('data.invoice.balance', '460.00');
    }

    public function test_deleting_a_payment_reopens_a_paid_invoice(): void
    {
        $invoice = $this->createInvoice();
        $paymentId = $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 1160])->json('data.id');

        $this->api()->deleteJson("/api/payment/{$paymentId}")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->api()->deleteJson("/api/payment/{$paymentId}", ['reason' => 'Bounced'])
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->assertSoftDeleted('payments', ['id' => $paymentId, 'deleted_reason' => 'Bounced']);
        $this->assertSame('INV_ISSUED', $invoice->fresh()->status->code);
    }

    public function test_paid_at_follows_the_payments_that_cover_the_invoice(): void
    {
        $invoice = $this->createInvoice();
        $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 500, 'payment_date' => '2026-03-10']);
        $this->assertNull($invoice->fresh()->paid_at);

        $paymentId = $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 660, 'payment_date' => '2026-03-15'])
            ->json('data.id');
        $this->assertSame('2026-03-15', $invoice->fresh()->paid_at->toDateString());

        $this->api()->deleteJson("/api/payment/{$paymentId}", ['reason' => 'Bounced'])->assertOk();
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_invoice_marked_as_paid_by_hand_gets_paid_at(): void
    {
        $invoice = $this->createInvoice();

        $this->changeInvoiceStatus($invoice, 'INV_PAID')->assertOk();
        $this->assertTrue($invoice->fresh()->paid_at->isToday());

        $this->changeInvoiceStatus($invoice, 'INV_ISSUED')->assertOk();
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_cancelling_a_payment_recalculates_the_invoice_status(): void
    {
        $invoice = $this->createInvoice();
        $payment = $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 1160]);

        $this->api()->postJson('/api/payment/'.$payment->json('data.id').'/status', [
            'status_id' => $this->statusId('PAY_CANCEL'),
        ])->assertOk();

        $this->assertSame('INV_ISSUED', $invoice->fresh()->status->code);
        $this->assertSame('1160.00', $invoice->fresh()->balance());
    }

    public function test_fully_paid_invoice_status_cannot_be_changed(): void
    {
        $invoice = $this->createInvoice();
        $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 1160])->assertCreated();

        $this->changeInvoiceStatus($invoice, 'INV_ISSUED')
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');

        $this->assertSame('INV_PAID', $invoice->fresh()->status->code);
        $this->changeInvoiceStatus($invoice, 'INV_PAID')->assertOk();
    }

    public function test_invoice_status_is_locked_until_its_payments_are_cancelled(): void
    {
        $invoice = $this->createInvoice();
        $paymentId = $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 500])->assertCreated()->json('data.id');

        $this->changeInvoiceStatus($invoice, 'INV_CANCELLED')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status_id');

        $this->api()->postJson("/api/payment/{$paymentId}/status", ['status_id' => $this->statusId('PAY_CANCEL')])
            ->assertOk();

        $this->changeInvoiceStatus($invoice, 'INV_CANCELLED')->assertOk();
    }

    public function test_moving_a_draft_payment_to_another_invoice_and_applying_it_recalculates_both(): void
    {
        $first = $this->createInvoice();
        $second = $this->createInvoice();
        $payment = $this->storePayment(['invoice_id' => $first->id, 'amount' => 1160, 'status_id' => $this->statusId('PAY_DRAFT')]);

        $this->updatePayment($payment->json('data.id'), ['invoice_id' => $second->id, 'amount' => 1160])->assertOk();

        $this->assertSame('INV_ISSUED', $first->fresh()->status->code);
        $this->assertSame('INV_PAID', $second->fresh()->status->code);
    }

    public function test_update_keeps_the_exchange_rate_unless_the_currency_changes(): void
    {
        $usd = Currency::query()->where('slug', 'USD')->firstOrFail();
        $draft = $this->statusId('PAY_DRAFT');
        $payment = $this->storePayment(['currency_id' => $usd->id, 'amount' => 10, 'status_id' => $draft]);
        $usd->update(['rate' => '18.000000']);

        $this->updatePayment($payment->json('data.id'), ['currency_id' => $usd->id, 'amount' => 12, 'status_id' => $draft])
            ->assertOk()
            ->assertJsonPath('data.exchange_rate', '17.500000');

        $this->updatePayment($payment->json('data.id'), ['amount' => 12, 'status_id' => $draft])
            ->assertOk()
            ->assertJsonPath('data.exchange_rate', '1.000000');
    }

    public function test_payment_gets_a_sequential_folio_that_cannot_be_edited(): void
    {
        $year = now()->year;
        $first = $this->storePayment(['status_id' => $this->statusId('PAY_DRAFT')])->assertCreated();
        $second = $this->storePayment()->assertCreated();

        $first->assertJsonPath('data.slug', sprintf('PY-%d-000001', $year));
        $second->assertJsonPath('data.slug', sprintf('PY-%d-000002', $year));

        $this->updatePayment($first->json('data.id'), ['slug' => 'PY-1999-999999', 'amount' => 20, 'status_id' => $this->statusId('PAY_DRAFT')])
            ->assertOk()
            ->assertJsonPath('data.slug', sprintf('PY-%d-000001', $year));
    }

    public function test_sale_is_taken_from_the_selected_invoice(): void
    {
        $first = $this->createInvoice();
        $second = $this->createInvoice();

        $draft = $this->statusId('PAY_DRAFT');
        $payment = $this->storePayment(['invoice_id' => $first->id, 'sale_id' => $second->sale_id, 'status_id' => $draft])
            ->assertCreated()
            ->assertJsonPath('data.sale_id', $first->sale_id)
            ->assertJsonPath('data.sale_slug', $first->sale->slug);

        $this->api()->getJson('/api/payment/'.$payment->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.sale_slug', $first->sale->slug);
        $this->api()->getJson('/api/payments')
            ->assertOk()
            ->assertJsonPath('data.0.sale_slug', $first->sale->slug);

        $this->updatePayment($payment->json('data.id'), ['invoice_id' => $second->id, 'status_id' => $draft])
            ->assertOk()
            ->assertJsonPath('data.sale_id', $second->sale_id);

        $this->updatePayment($payment->json('data.id'), ['invoice_id' => null, 'status_id' => $draft])
            ->assertOk()
            ->assertJsonPath('data.sale_id', null)
            ->assertJsonPath('data.sale_slug', null);
    }

    public function test_invoice_of_another_contact_is_rejected(): void
    {
        $invoice = $this->createInvoice(Contact::factory()->create());

        $this->storePayment(['invoice_id' => $invoice->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice_id');
    }

    public function test_cancelled_invoice_does_not_accept_payments(): void
    {
        $invoice = $this->createInvoice(status: 'INV_CANCELLED');

        $this->storePayment(['invoice_id' => $invoice->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice_id');
    }

    public function test_payment_without_invoice_is_stored(): void
    {
        $invoice = $this->createInvoice();

        $this->storePayment(['amount' => 5000])
            ->assertCreated()
            ->assertJsonPath('data.invoice_id', null)
            ->assertJsonPath('data.invoice', null);

        $this->assertSame('INV_ISSUED', $invoice->fresh()->status->code);
    }

    public function test_payload_is_validated(): void
    {
        $this->api()->postJson('/api/payment', ['amount' => 0, 'payment_date' => '30/09/2026'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'contact_id', 'status_id', 'payment_date', 'amount', 'currency_id', 'payment_method_id',
            ]);

        $this->storePayment(['status_id' => $this->statusId('INV_PAID')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status_id');
    }

    public function test_it_lists_filters_and_sorts_payments(): void
    {
        $invoice = $this->createInvoice();
        $old = $this->storePayment(['invoice_id' => $invoice->id, 'amount' => 100, 'payment_date' => '2026-01-10']);
        $recent = $this->storePayment(['amount' => 250, 'payment_date' => '2026-03-15']);

        $this->api()->getJson('/api/payments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $recent->json('data.id'))
            ->assertJsonPath('data.1.id', $old->json('data.id'))
            ->assertJsonPath('data.0.slug', $recent->json('data.slug'))
            ->assertJsonPath('data.1.invoice.balance', '1060.00');

        $this->assertListIds('filter[slug]='.$recent->json('data.slug'), [$recent->json('data.id')]);
        $this->assertListIds('filter[invoice_slug]='.$invoice->slug, [$old->json('data.id')]);
        $this->assertListIds('filter[invoice_id]='.$invoice->id, [$old->json('data.id')]);
        $this->assertListIds('filter[amount]=250', [$recent->json('data.id')]);
        $this->assertListIds('filter[payment_date]=2026-03-01,2026-03-31', [$recent->json('data.id')]);
        $this->assertListIds('filter[contact_name]='.urlencode($this->contact->name), [
            $recent->json('data.id'), $old->json('data.id'),
        ]);
        $this->assertListIds('sort=amount', [$old->json('data.id'), $recent->json('data.id')]);
        $this->assertListIds('sort=-slug', [$recent->json('data.id'), $old->json('data.id')]);

        $this->api()->getJson('/api/payment/'.$old->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.slug', $old->json('data.slug'))
            ->assertJsonPath('data.invoice.id', $invoice->id);

        $this->api()->getJson("/api/invoice/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.payments.0.slug', $old->json('data.slug'));
    }

    public function test_pending_invoice_filter_returns_only_invoices_with_balance(): void
    {
        $paid = $this->createInvoice();
        $partial = $this->createInvoice();
        $unpaid = $this->createInvoice();
        $this->createInvoice(status: 'INV_CANCELLED');
        $this->createInvoice(Contact::factory()->create());
        $this->storePayment(['invoice_id' => $paid->id, 'amount' => 1160]);
        $this->storePayment(['invoice_id' => $partial->id, 'amount' => 100]);

        $response = $this->api()
            ->getJson("/api/invoices?filter[contact_id]={$this->contact->id}&filter[pending]=1&sort=id")
            ->assertOk();

        $this->assertSame([$partial->id, $unpaid->id], array_column($response->json('data'), 'id'));
        $response->assertJsonPath('data.0.paid_amount', '100.00')
            ->assertJsonPath('data.0.balance', '1060.00')
            ->assertJsonPath('data.0.exchange_rate', '1.000000');
    }

    /**
     * @param  list<int>  $expected
     */
    private function assertListIds(string $query, array $expected): void
    {
        $response = $this->api()->getJson('/api/payments?'.$query)->assertOk();

        $this->assertSame($expected, array_column($response->json('data'), 'id'));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function storePayment(array $extra = []): TestResponse
    {
        return $this->api()->postJson('/api/payment', $this->payload($extra));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function updatePayment(int $id, array $extra): TestResponse
    {
        return $this->api()->putJson("/api/payment/{$id}", $this->payload($extra));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $extra): array
    {
        return array_merge([
            'contact_id' => $this->contact->id,
            'status_id' => $this->statusId('PAY_APPLIED'),
            'payment_date' => now()->toDateString(),
            'amount' => 100,
            'currency_id' => $this->mxn->id,
            'payment_method_id' => PaymentMethod::query()->where('slug', 'transfer')->value('id'),
            'reference' => 'SPEI 123',
        ], $extra);
    }

    private function changeInvoiceStatus(Invoice $invoice, string $status): TestResponse
    {
        return $this->api()->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId($status)]);
    }

    private function createInvoice(?Contact $contact = null, string $status = 'INV_ISSUED'): Invoice
    {
        $id = $this->api()->postJson('/api/invoice', [
            'contact_id' => ($contact ?? $this->contact)->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $this->statusId($status),
            'currency_id' => $this->mxn->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        return Invoice::query()->findOrFail($id);
    }

    private function statusId(string $code): int
    {
        return Status::query()->where('code', $code)->value('id');
    }

    private function createProduct(): Product
    {
        $product = Product::query()->create([
            'type' => 'service',
            'name' => 'Consulting',
            'slug' => 'consulting-'.fake()->unique()->numerify('###'),
            'description' => 'Consulting service',
            'currency_id' => $this->mxn->id,
            'price_unit' => 1000,
        ]);

        $product->taxes()->attach(Tax::query()->where('slug', 'iva_16')->value('id'));

        return $product;
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->actor)->createToken('api')->plainTextToken);
    }
}
