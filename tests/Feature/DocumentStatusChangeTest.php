<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Quote;
use App\Models\SaleLog;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentStatusChangeTest extends TestCase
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
        $this->contact = Contact::factory()->create(['user_id' => $this->actor->id, 'client_at' => null]);
        $this->mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $this->product = $this->createProduct();
    }

    public function test_status_routes_require_authentication(): void
    {
        $this->postJson('/api/quote/1/status', [])->assertUnauthorized();
        $this->postJson('/api/invoice/1/status', [])->assertUnauthorized();
        $this->postJson('/api/payment/1/status', [])->assertUnauthorized();
    }

    public function test_status_routes_require_the_edit_permission(): void
    {
        $quote = $this->createQuote();
        $invoice = $this->createInvoice();
        // On its own invoice: a payment locks the invoice it belongs to.
        $payment = $this->createPayment($this->createInvoice(), 100, 'PAY_DRAFT');
        $user = User::factory()->create(['role' => 'user', 'language' => Language::English]);
        $this->grantPermission($user, 'GET_QUOTES', 'GET_INVOICES', 'GET_PAYMENTS');

        $this->api($user)->postJson("/api/quote/{$quote->id}/status", ['status_id' => $this->statusId('QT_SENT')])
            ->assertForbidden();
        $this->api($user)->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId('INV_APPLIED')])
            ->assertForbidden();
        $this->api($user)->postJson("/api/payment/{$payment->id}/status", ['status_id' => $this->statusId('PAY_APPLIED')])
            ->assertForbidden();

        $this->grantPermission($user, 'PUT_QUOTE_ID', 'PUT_INVOICE_ID', 'PUT_PAYMENT_ID');

        $this->api($user)->postJson("/api/quote/{$quote->id}/status", ['status_id' => $this->statusId('QT_SENT')])
            ->assertOk();
        $this->api($user)->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId('INV_APPLIED')])
            ->assertOk();
        $this->api($user)->postJson("/api/payment/{$payment->id}/status", ['status_id' => $this->statusId('PAY_APPLIED')])
            ->assertOk();
    }

    public function test_quote_status_changes_without_touching_items_or_exchange_rate(): void
    {
        $quote = $this->createQuote();
        $quote->update(['exchange_rate' => '1.234567']);
        $itemIds = $quote->items()->pluck('id')->all();
        $total = (string) $quote->fresh()->total;

        $this->api()->postJson("/api/quote/{$quote->id}/status", ['status_id' => $this->statusId('QT_SENT')])
            ->assertOk()
            ->assertJsonPath('data.status_id', $this->statusId('QT_SENT'))
            ->assertJsonPath('data.status.code', 'QT_SENT');

        $fresh = $quote->fresh();
        $this->assertSame('1.234567', number_format((float) $fresh->exchange_rate, 6, '.', ''));
        $this->assertSame($total, (string) $fresh->total);
        $this->assertSame($itemIds, $quote->items()->pluck('id')->all());
        $this->assertDatabaseHas('sale_logs', ['sale_id' => $quote->sale_id, 'name' => 'Draft => Sent']);
    }

    public function test_same_quote_status_does_not_write_a_log(): void
    {
        $quote = $this->createQuote();
        $logs = SaleLog::query()->where('sale_id', $quote->sale_id)->count();

        $this->api()->postJson("/api/quote/{$quote->id}/status", ['status_id' => $this->statusId('QT_DRAFT')])
            ->assertOk();

        $this->assertSame($logs, SaleLog::query()->where('sale_id', $quote->sale_id)->count());
    }

    public function test_completed_quote_with_an_invoice_cannot_change_status(): void
    {
        $quote = $this->createQuote();
        $this->createInvoice(['sale_id' => $quote->sale_id, 'quote_id' => $quote->id]);
        $this->assertSame('QT_ACCEPTED', $quote->fresh()->status->code);

        $this->api()->postJson("/api/quote/{$quote->id}/status", ['status_id' => $this->statusId('QT_SENT')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');

        $this->assertSame('QT_ACCEPTED', $quote->fresh()->status->code);
    }

    public function test_status_of_another_type_is_rejected(): void
    {
        $quote = $this->createQuote();
        $invoice = $this->createInvoice();
        $payment = $this->createPayment($invoice, 100, 'PAY_DRAFT');

        $this->api()->postJson("/api/quote/{$quote->id}/status", ['status_id' => $this->statusId('INV_ISSUED')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The selected status is invalid for a quote.');
        $this->api()->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId('QT_SENT')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The selected status is invalid for an invoice.');
        $this->api()->postJson("/api/payment/{$payment->id}/status", ['status_id' => $this->statusId('INV_PAID')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The selected status is invalid for a payment.');
        $this->api()->postJson("/api/payment/{$payment->id}/status", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status_id');
    }

    public function test_invoice_status_changes_without_touching_items(): void
    {
        $invoice = $this->createInvoice();
        $itemIds = $invoice->items()->pluck('id')->all();

        $this->api()->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId('INV_APPLIED')])
            ->assertOk()
            ->assertJsonPath('data.status.code', 'INV_APPLIED');

        $this->assertSame($itemIds, $invoice->items()->pluck('id')->all());
        $this->assertDatabaseHas('sale_logs', ['sale_id' => $invoice->sale_id, 'name' => 'Issued => Applied']);
    }

    public function test_invoice_moved_to_paid_gets_paid_at_until_it_moves_back(): void
    {
        $invoice = $this->createInvoice();

        $this->api()->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId('INV_PAID')])
            ->assertOk();
        $this->assertTrue($invoice->fresh()->paid_at->isToday());

        $this->api()->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId('INV_ISSUED')])
            ->assertOk();
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_fully_paid_invoice_status_cannot_be_changed(): void
    {
        $invoice = $this->createInvoice();
        $this->createPayment($invoice, 1160, 'PAY_APPLIED');
        $this->assertSame('INV_PAID', $invoice->fresh()->status->code);

        $this->api()->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId('INV_ISSUED')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');

        $this->assertSame('INV_PAID', $invoice->fresh()->status->code);
    }

    public function test_payment_status_change_resyncs_the_invoice(): void
    {
        $invoice = $this->createInvoice();
        $payment = $this->createPayment($invoice, 1160, 'PAY_DRAFT');
        $this->assertSame('INV_ISSUED', $invoice->fresh()->status->code);

        $this->api()->postJson("/api/payment/{$payment->id}/status", ['status_id' => $this->statusId('PAY_APPLIED')])
            ->assertOk()
            ->assertJsonPath('data.status.code', 'PAY_APPLIED')
            ->assertJsonPath('data.invoice.balance', '0.00');
        $this->assertSame('INV_PAID', $invoice->fresh()->status->code);

        $this->api()->postJson("/api/payment/{$payment->id}/status", ['status_id' => $this->statusId('PAY_CANCEL')])
            ->assertOk()
            ->assertJsonPath('data.invoice.balance', '1160.00');
        $this->assertSame('INV_ISSUED', $invoice->fresh()->status->code);
    }

    public function test_applying_a_payment_beyond_the_balance_is_rejected(): void
    {
        $invoice = $this->createInvoice();
        $this->createPayment($invoice, 1160, 'PAY_APPLIED');
        $extra = $this->createPayment($invoice, 100, 'PAY_DRAFT');

        $this->api()->postJson("/api/payment/{$extra->id}/status", ['status_id' => $this->statusId('PAY_APPLIED')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this->assertSame('PAY_DRAFT', $extra->fresh()->status->code);
    }

    private function createQuote(): Quote
    {
        $id = $this->api()->postJson('/api/quote', [
            'contact_id' => $this->contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $this->statusId('QT_DRAFT'),
            'currency_id' => $this->mxn->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        return Quote::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function createInvoice(array $extra = []): Invoice
    {
        $id = $this->api()->postJson('/api/invoice', array_merge([
            'contact_id' => $this->contact->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $this->statusId('INV_ISSUED'),
            'currency_id' => $this->mxn->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ], $extra))->assertCreated()->json('data.id');

        return Invoice::query()->findOrFail($id);
    }

    private function createPayment(Invoice $invoice, int $amount, string $status): Payment
    {
        $id = $this->api()->postJson('/api/payment', [
            'contact_id' => $this->contact->id,
            'invoice_id' => $invoice->id,
            'status_id' => $this->statusId($status),
            'payment_date' => now()->toDateString(),
            'amount' => $amount,
            'currency_id' => $this->mxn->id,
            'payment_method_id' => PaymentMethod::query()->where('slug', 'transfer')->value('id'),
        ])->assertCreated()->json('data.id');

        return Payment::query()->findOrFail($id);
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
