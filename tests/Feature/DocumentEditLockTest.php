<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Enums\StatusLifecycle;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DocumentEditLockTest extends TestCase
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

    public function test_sent_quotes_and_applied_invoices_are_frozen(): void
    {
        $this->assertSame(StatusLifecycle::Freeze, Status::query()->where('code', 'QT_SENT')->firstOrFail()->status);
        $this->assertSame(StatusLifecycle::Freeze, Status::query()->where('code', 'INV_APPLIED')->firstOrFail()->status);
    }

    public function test_frozen_completed_or_cancelled_quotes_cannot_be_edited(): void
    {
        foreach (['QT_SENT', 'QT_ACCEPTED', 'QT_CANCELLED'] as $code) {
            $quote = $this->createQuote($code);

            $this->updateQuote($quote, 'QT_DRAFT', quantity: 3)
                ->assertUnprocessable()
                ->assertJsonPath('errors.status_id.0', 'The record cannot be modified in its current status.');

            $fresh = $quote->fresh();
            $this->assertSame($code, $fresh->status->code);
            $this->assertSame('1160.00', (string) $fresh->total);
            $this->assertSame(1, $fresh->items()->count());
        }
    }

    public function test_frozen_paid_or_cancelled_invoices_cannot_be_edited(): void
    {
        foreach (['INV_APPLIED', 'INV_PAID', 'INV_CANCELLED'] as $code) {
            $invoice = $this->createInvoice($code);

            $this->updateInvoice($invoice, 'INV_ISSUED', quantity: 3)
                ->assertUnprocessable()
                ->assertJsonPath('errors.status_id.0', 'The record cannot be modified in its current status.');

            $fresh = $invoice->fresh();
            $this->assertSame($code, $fresh->status->code);
            $this->assertSame('1160.00', (string) $fresh->total);
        }
    }

    public function test_a_frozen_document_can_be_unfrozen_through_the_status_route_and_edited(): void
    {
        $quote = $this->createQuote('QT_SENT');
        $invoice = $this->createInvoice('INV_APPLIED');

        $this->api()->postJson("/api/quote/{$quote->id}/status", ['status_id' => $this->statusId('QT_DRAFT')])->assertOk();
        $this->api()->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId('INV_ISSUED')])->assertOk();

        $this->updateQuote($quote, 'QT_DRAFT', quantity: 3)->assertOk()->assertJsonPath('data.total', '3480.00');
        $this->updateInvoice($invoice, 'INV_ISSUED', quantity: 3)->assertOk()->assertJsonPath('data.total', '3480.00');
    }

    public function test_frozen_documents_cannot_be_deleted(): void
    {
        $quote = $this->createQuote('QT_SENT');
        $invoice = $this->createInvoice('INV_APPLIED');

        $this->api()->deleteJson("/api/quote/{$quote->id}", ['reason' => 'Duplicated record'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be deleted because it is frozen.');
        $this->api()->deleteJson("/api/invoice/{$invoice->id}", ['reason' => 'Duplicated record'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be deleted because it is frozen.');

        $this->assertNotSoftDeleted('quotes', ['id' => $quote->id]);
        $this->assertNotSoftDeleted('invoices', ['id' => $invoice->id]);
    }

    public function test_a_clone_always_starts_as_an_editable_draft(): void
    {
        foreach (['QT_DRAFT', 'QT_SENT', 'QT_ACCEPTED', 'QT_CANCELLED', 'QT_EXPIRED'] as $code) {
            $source = $this->createQuote($code);

            $copyId = $this->api()->postJson("/api/quote/{$source->id}/clone")
                ->assertCreated()
                ->assertJsonPath('data.status.code', 'QT_DRAFT')
                ->json('data.id');

            $this->updateQuote(Quote::query()->findOrFail($copyId), 'QT_DRAFT', quantity: 2)->assertOk();
            $this->assertSame($code, $source->fresh()->status->code);
        }
    }

    public function test_a_quote_with_a_live_invoice_is_locked_until_the_invoice_is_cancelled(): void
    {
        $quote = $this->createQuote('QT_DRAFT');
        $invoice = $this->createInvoice('INV_ISSUED', ['sale_id' => $quote->sale_id, 'quote_id' => $quote->id]);
        // Back to draft so only the invoice, not the accepted status, locks it.
        $quote->refresh()->update(['status_id' => $this->statusId('QT_DRAFT')]);

        $this->updateQuote($quote, 'QT_DRAFT', quantity: 3)
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');
        $this->api()->postJson("/api/quote/{$quote->id}/status", ['status_id' => $this->statusId('QT_REJECTED')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');
        $this->api()->deleteJson("/api/quote/{$quote->id}", ['reason' => 'Duplicated record'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');

        $this->api()->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId('INV_CANCELLED')])
            ->assertOk();

        $this->updateQuote($quote, 'QT_DRAFT', quantity: 3)->assertOk();
        $this->api()->deleteJson("/api/quote/{$quote->id}", ['reason' => 'Duplicated record'])->assertOk();
    }

    public function test_an_invoice_with_payments_is_locked_until_they_are_cancelled(): void
    {
        $invoice = $this->createInvoice('INV_ISSUED');
        $paymentId = $this->createPayment($invoice, 'PAY_DRAFT');

        $this->updateInvoice($invoice, 'INV_ISSUED', quantity: 3)
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');
        $this->api()->postJson("/api/invoice/{$invoice->id}/status", ['status_id' => $this->statusId('INV_CANCELLED')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');
        $this->api()->deleteJson("/api/invoice/{$invoice->id}", ['reason' => 'Duplicated record'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');

        $this->api()->postJson("/api/payment/{$paymentId}/status", ['status_id' => $this->statusId('PAY_CANCEL')])
            ->assertOk();

        $this->updateInvoice($invoice, 'INV_ISSUED', quantity: 3)->assertOk();
        $this->api()->deleteJson("/api/invoice/{$invoice->id}", ['reason' => 'Duplicated record'])->assertOk();
    }

    public function test_an_opportunity_with_a_live_quote_can_change_status_but_not_be_edited_or_deleted(): void
    {
        $opportunity = $this->createOpportunity();
        $quote = $this->createQuote('QT_DRAFT', ['sale_id' => $opportunity['sale_id']]);

        $this->updateOpportunity($opportunity['id'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');
        $this->api()->deleteJson("/api/opportunity/{$opportunity['id']}", ['reason' => 'Duplicated record'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');
        $this->api()->postJson("/api/opportunity/{$opportunity['id']}/status", ['status_id' => $this->statusId('OPP_NEGOTIATION')])
            ->assertOk();

        $this->api()->postJson("/api/quote/{$quote->id}/status", ['status_id' => $this->statusId('QT_REJECTED')])
            ->assertOk();

        $this->updateOpportunity($opportunity['id'])->assertOk();
    }

    public function test_invoicing_and_paying_still_move_locked_documents_automatically(): void
    {
        $opportunity = $this->createOpportunity();
        $quote = $this->createQuote('QT_SENT', ['sale_id' => $opportunity['sale_id']]);
        $invoice = $this->createInvoice('INV_ISSUED', ['sale_id' => $opportunity['sale_id'], 'quote_id' => $quote->id]);

        $this->assertSame('QT_ACCEPTED', $quote->fresh()->status->code);
        $this->assertSame('OPP_WON', Status::query()->whereKey(
            Opportunity::query()->findOrFail($opportunity['id'])->status_id
        )->value('code'));

        $this->api()->postJson("/api/opportunity/{$opportunity['id']}/status", ['status_id' => $this->statusId('OPP_NEGOTIATION')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');

        $this->createPayment($invoice, 'PAY_APPLIED', amount: 1160);

        $this->assertSame('INV_PAID', $invoice->fresh()->status->code);
    }

    public function test_frozen_documents_count_as_active(): void
    {
        $quote = $this->createQuote('QT_DRAFT');
        $this->createInvoice('INV_APPLIED', ['sale_id' => $quote->sale_id, 'quote_id' => $quote->id]);

        $this->assertSame('QT_ACCEPTED', $quote->fresh()->status->code);
        $this->api()->postJson("/api/quote/{$quote->id}/status", ['status_id' => $this->statusId('QT_REJECTED')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The record cannot be modified or deleted because it has related documents.');

        $sent = $this->createQuote('QT_SENT');

        $this->api()->getJson('/api/quotes?filter[open]=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $sent->id);
    }

    public function test_lists_and_details_expose_the_lock_flags_of_crm_documents(): void
    {
        $opportunity = $this->createOpportunity();
        $quote = $this->createQuote('QT_DRAFT', ['sale_id' => $opportunity['sale_id']]);
        $sent = $this->createQuote('QT_SENT', ['sale_id' => $opportunity['sale_id']]);
        $invoice = $this->createInvoice('INV_ISSUED');
        $paid = $this->createInvoice('INV_PAID');

        $this->assertLockFlags("/api/quotes?filter[id]={$quote->id}", "/api/quote/{$quote->id}", [true, true, true]);
        $this->assertLockFlags("/api/quotes?filter[id]={$sent->id}", "/api/quote/{$sent->id}", [false, true, false]);
        $this->assertLockFlags("/api/invoices?filter[id]={$invoice->id}", "/api/invoice/{$invoice->id}", [true, true, true]);
        $this->assertLockFlags("/api/invoices?filter[id]={$paid->id}", "/api/invoice/{$paid->id}", [false, true, false]);
        $this->assertLockFlags(
            "/api/opportunities?filter[id]={$opportunity['id']}",
            "/api/opportunity/{$opportunity['id']}",
            [false, true, false]
        );

        $this->createPayment($invoice, 'PAY_DRAFT');
        $this->createInvoice('INV_ISSUED', ['sale_id' => $opportunity['sale_id'], 'quote_id' => $quote->id]);
        $quote->refresh()->update(['status_id' => $this->statusId('QT_DRAFT')]);

        $this->assertLockFlags("/api/quotes?filter[id]={$quote->id}", "/api/quote/{$quote->id}", [false, false, false]);
        $this->assertLockFlags("/api/invoices?filter[id]={$invoice->id}", "/api/invoice/{$invoice->id}", [false, false, false]);
        $this->assertLockFlags(
            "/api/opportunities?filter[id]={$opportunity['id']}",
            "/api/opportunity/{$opportunity['id']}",
            [false, false, false]
        );
    }

    /**
     * @param  array{bool, bool, bool}  $flags  can_edit, can_change_status, can_delete
     */
    private function assertLockFlags(string $listUrl, string $detailUrl, array $flags): void
    {
        [$edit, $status, $delete] = $flags;

        $this->api()->getJson($listUrl)
            ->assertOk()
            ->assertJsonPath('data.0.can_edit', $edit)
            ->assertJsonPath('data.0.can_change_status', $status)
            ->assertJsonPath('data.0.can_delete', $delete);
        $this->api()->getJson($detailUrl)
            ->assertOk()
            ->assertJsonPath('data.can_edit', $edit)
            ->assertJsonPath('data.can_change_status', $status)
            ->assertJsonPath('data.can_delete', $delete);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function createQuote(string $status, array $extra = []): Quote
    {
        $id = $this->api()->postJson('/api/quote', array_merge([
            'contact_id' => $this->contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $this->statusId($status),
            'currency_id' => $this->mxn->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ], $extra))->assertCreated()->json('data.id');

        return Quote::query()->findOrFail($id);
    }

    /**
     * @return array{id: int, sale_id: int}
     */
    private function createOpportunity(): array
    {
        $response = $this->api()->postJson('/api/opportunity', [
            'contact_id' => $this->contact->id,
            'name' => 'Enterprise deal',
            'currency_id' => $this->mxn->id,
            'amount' => 1000,
            'user_id' => $this->actor->id,
            'status_id' => $this->statusId('OPP_PROSPECTING'),
        ])->assertCreated();

        return ['id' => $response->json('data.id'), 'sale_id' => $response->json('data.sale_id')];
    }

    private function updateOpportunity(int $id): TestResponse
    {
        return $this->api()->putJson("/api/opportunity/{$id}", [
            'name' => 'Renamed deal',
            'currency_id' => $this->mxn->id,
            'amount' => 2500,
            'user_id' => $this->actor->id,
        ]);
    }

    private function createPayment(Invoice $invoice, string $status, int $amount = 100): int
    {
        return $this->api()->postJson('/api/payment', [
            'contact_id' => $this->contact->id,
            'invoice_id' => $invoice->id,
            'status_id' => $this->statusId($status),
            'payment_date' => now()->toDateString(),
            'amount' => $amount,
            'currency_id' => $this->mxn->id,
            'payment_method_id' => PaymentMethod::query()->where('slug', 'transfer')->value('id'),
        ])->assertCreated()->json('data.id');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function createInvoice(string $status, array $extra = []): Invoice
    {
        $id = $this->api()->postJson('/api/invoice', array_merge([
            'contact_id' => $this->contact->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $this->statusId($status),
            'currency_id' => $this->mxn->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ], $extra))->assertCreated()->json('data.id');

        return Invoice::query()->findOrFail($id);
    }

    private function updateQuote(Quote $quote, string $status, int $quantity): TestResponse
    {
        return $this->api()->putJson("/api/quote/{$quote->id}", [
            'expiration_date' => now()->addDays(30)->toDateString(),
            'status_id' => $this->statusId($status),
            'currency_id' => $this->mxn->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
        ]);
    }

    private function updateInvoice(Invoice $invoice, string $status, int $quantity): TestResponse
    {
        return $this->api()->putJson("/api/invoice/{$invoice->id}", [
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $this->statusId($status),
            'currency_id' => $this->mxn->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
        ]);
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

    private function api(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->actor->createToken('api')->plainTextToken);
    }
}
