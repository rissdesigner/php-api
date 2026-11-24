<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\Currency;
use App\Models\Product;
use App\Models\Quote;
use App\Models\SaleLog;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SaleAutomaticLogsTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Contact $contact;

    private Currency $currency;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->contact = Contact::factory()->create(['user_id' => $this->actor->id]);
        $this->currency = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $this->product = $this->createProduct();
    }

    public function test_quote_status_change_writes_a_sale_log(): void
    {
        $quote = $this->storeQuote('QT_DRAFT');

        $this->updateQuote($quote->json('data.id'), 'QT_SENT')->assertOk();
        $this->updateQuoteStatus($quote->json('data.id'), 'QT_SENT')->assertOk();

        $this->assertSame(
            ['Draft => Sent'],
            SaleLog::query()->where('sale_id', $quote->json('data.sale_id'))->pluck('name')->all()
        );
    }

    public function test_invoice_status_change_writes_a_sale_log(): void
    {
        $invoice = $this->storeInvoice('INV_DRAFT');

        $this->updateInvoice($invoice->json('data.id'), 'INV_ISSUED')->assertOk();

        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $invoice->json('data.sale_id'),
            'name' => 'Draft => Issued',
            'created_by' => $this->actor->id,
        ]);
    }

    public function test_cloning_a_quote_writes_a_sale_log(): void
    {
        $quote = $this->storeQuote('QT_DRAFT');

        $copy = $this->api()->postJson('/api/quote/'.$quote->json('data.id').'/clone')->assertCreated();

        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $quote->json('data.sale_id'),
            'name' => "Quote {$copy->json('data.slug')} cloned from quote {$quote->json('data.slug')}",
        ]);
    }

    public function test_adding_a_quote_to_an_opportunity_writes_a_sale_log(): void
    {
        $opportunity = $this->storeOpportunity();

        $quote = $this->storeQuote('QT_DRAFT', ['sale_id' => $opportunity->json('data.sale_id')]);

        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $opportunity->json('data.sale_id'),
            'name' => "Quote {$quote->json('data.slug')} added to opportunity {$opportunity->json('data.slug')}",
        ]);
    }

    public function test_invoicing_a_quote_accepts_it_wins_the_opportunity_and_makes_the_contact_a_client(): void
    {
        $opportunity = $this->storeOpportunity();
        $saleId = $opportunity->json('data.sale_id');
        $quote = $this->storeQuote('QT_SENT', ['sale_id' => $saleId]);

        $invoice = $this->storeInvoice('INV_ISSUED', ['sale_id' => $saleId, 'quote_id' => $quote->json('data.id')]);

        $this->assertSame('QT_ACCEPTED', $this->statusCode('quotes', $quote->json('data.id')));
        $this->assertSame('OPP_WON', $this->statusCode('opportunities', $opportunity->json('data.id')));
        $this->assertNotNull($this->contact->fresh()->client_at);
        $this->assertSame('CN_CLIENT', $this->contact->fresh()->status->code);

        $logs = SaleLog::query()->where('sale_id', $saleId)->pluck('name')->all();
        $this->assertContains("Invoice {$invoice->json('data.slug')} generated from quote {$quote->json('data.slug')}", $logs);
        $this->assertContains('Sent => Accepted', $logs);
        $this->assertContains('Prospecting => Won', $logs);
        $this->assertTrue(
            ContactLog::query()->where('contact_id', $this->contact->id)->where('name', 'like', '% => Client')->exists()
        );
    }

    public function test_an_existing_client_is_not_logged_again(): void
    {
        $clientStatus = Status::query()->where('code', 'CN_CLIENT')->firstOrFail();
        $clientAt = now()->subYear()->startOfSecond();
        $this->contact->update(['status_id' => $clientStatus->id, 'client_at' => $clientAt]);
        $quote = $this->storeQuote('QT_SENT');

        $this->storeInvoice('INV_ISSUED', ['sale_id' => $quote->json('data.sale_id'), 'quote_id' => $quote->json('data.id')]);

        $this->assertSame(0, ContactLog::query()->where('contact_id', $this->contact->id)->count());
        $this->assertTrue($clientAt->equalTo($this->contact->fresh()->client_at));
    }

    public function test_an_active_invoice_locks_the_quote_and_opportunity_status_until_cancelled(): void
    {
        $opportunity = $this->storeOpportunity();
        $saleId = $opportunity->json('data.sale_id');
        $quote = $this->storeQuote('QT_SENT', ['sale_id' => $saleId]);
        $invoice = $this->storeInvoice('INV_ISSUED', ['sale_id' => $saleId, 'quote_id' => $quote->json('data.id')]);

        $this->updateQuoteStatus($quote->json('data.id'), 'QT_REJECTED')->assertUnprocessable()->assertJsonValidationErrors('status_id');
        $this->updateOpportunityStatus($opportunity->json('data.id'), 'OPP_NEGOTIATION')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status_id');
        $this->updateQuoteStatus($quote->json('data.id'), 'QT_ACCEPTED')->assertOk();

        $this->updateInvoice($invoice->json('data.id'), 'INV_CANCELLED')->assertOk();

        $this->updateQuoteStatus($quote->json('data.id'), 'QT_REJECTED')->assertOk();
        $this->updateOpportunityStatus($opportunity->json('data.id'), 'OPP_NEGOTIATION')->assertOk();
    }

    public function test_deleting_sale_documents_stores_and_logs_the_reason(): void
    {
        $opportunity = $this->storeOpportunity();
        $saleId = $opportunity->json('data.sale_id');
        $quote = $this->storeQuote('QT_DRAFT', ['sale_id' => $saleId]);
        $invoice = $this->storeInvoice('INV_DRAFT', ['sale_id' => $saleId]);

        $this->api()->deleteJson('/api/invoice/'.$invoice->json('data.id'), ['reason' => 'Wrong amount'])->assertOk();
        $this->api()->deleteJson('/api/quote/'.$quote->json('data.id'), ['reason' => 'Duplicated'])->assertOk();
        $this->api()->deleteJson('/api/opportunity/'.$opportunity->json('data.id'), ['reason' => 'Duplicated record'])->assertOk();

        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $saleId,
            'name' => "Invoice {$invoice->json('data.slug')} deleted",
            'description' => 'Wrong amount',
        ]);
        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $saleId,
            'name' => "Quote {$quote->json('data.slug')} deleted",
            'description' => 'Duplicated',
        ]);
        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $saleId,
            'name' => "Opportunity {$opportunity->json('data.slug')} deleted",
            'description' => 'Duplicated record',
        ]);
        $this->assertSoftDeleted('invoices', ['id' => $invoice->json('data.id'), 'deleted_reason' => 'Wrong amount']);
        $this->assertSoftDeleted('quotes', ['id' => $quote->json('data.id'), 'deleted_reason' => 'Duplicated']);
        $this->assertSoftDeleted('opportunities', [
            'id' => $opportunity->json('data.id'),
            'deleted_reason' => 'Duplicated record',
        ]);
    }

    public function test_documents_with_completed_status_cannot_be_deleted(): void
    {
        $opportunity = $this->storeOpportunity();
        $saleId = $opportunity->json('data.sale_id');
        $quote = $this->storeQuote('QT_DRAFT', ['sale_id' => $saleId]);
        $invoice = $this->storeInvoice('INV_PAID', ['sale_id' => $saleId]);

        $this->api()->deleteJson('/api/invoice/'.$invoice->json('data.id'), ['reason' => 'Duplicated record'])->assertUnprocessable();
        $this->api()->deleteJson('/api/opportunity/'.$opportunity->json('data.id'), ['reason' => 'Duplicated record'])->assertUnprocessable();

        $accepted = $this->storeQuote('QT_ACCEPTED', ['sale_id' => $saleId]);
        $this->api()->deleteJson('/api/quote/'.$accepted->json('data.id'), ['reason' => 'Duplicated record'])->assertUnprocessable();
        $this->api()->deleteJson('/api/quote/'.$quote->json('data.id'), ['reason' => 'Duplicated record'])->assertOk();

        $this->assertNotSoftDeleted('invoices', ['id' => $invoice->json('data.id')]);
        $this->assertNotSoftDeleted('opportunities', ['id' => $opportunity->json('data.id')]);
    }

    public function test_quote_with_a_completed_invoice_cannot_be_deleted(): void
    {
        $quote = $this->storeQuote('QT_DRAFT');
        $this->storeInvoice('INV_PAID', ['sale_id' => $quote->json('data.sale_id'), 'quote_id' => $quote->json('data.id')]);
        $this->reopenQuote($quote->json('data.id'));

        $this->api()->deleteJson('/api/quote/'.$quote->json('data.id'), ['reason' => 'Duplicated record'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status_id');
    }

    public function test_contact_with_active_documents_cannot_be_deleted(): void
    {
        $this->storeOpportunity();

        $this->api()->deleteJson('/api/contact/'.$this->contact->id, ['reason' => 'Duplicated record'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact');

        $this->assertNotSoftDeleted($this->contact);
    }

    public function test_deleting_a_contact_stores_and_logs_the_reason(): void
    {
        $this->api()->deleteJson('/api/contact/'.$this->contact->id, ['reason' => 'Requested by client'])->assertOk();

        $this->assertSoftDeleted('contacts', ['id' => $this->contact->id, 'deleted_reason' => 'Requested by client']);
        $this->assertDatabaseHas('contact_logs', [
            'contact_id' => $this->contact->id,
            'name' => 'Contact deleted',
            'description' => 'Requested by client',
            'created_by' => $this->actor->id,
        ]);
    }

    public function test_delete_requires_a_trimmed_reason_of_at_most_500_characters(): void
    {
        $quote = $this->storeQuote('QT_DRAFT');
        $url = '/api/quote/'.$quote->json('data.id');

        $this->api()->deleteJson($url)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->api()->deleteJson($url, ['reason' => '   '])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->api()->deleteJson($url, ['reason' => str_repeat('a', 501)])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['reason']]);
        $this->assertNotSoftDeleted('quotes', ['id' => $quote->json('data.id')]);

        $this->api()->deleteJson($url, ['reason' => '  '.str_repeat('a', 500).'  '])->assertOk();
        $this->assertSoftDeleted('quotes', ['id' => $quote->json('data.id'), 'deleted_reason' => str_repeat('a', 500)]);
    }

    /**
     * Invoicing accepts the quote; move it back so only the completed invoice blocks the delete.
     */
    private function reopenQuote(int $quoteId): void
    {
        Quote::query()->whereKey($quoteId)->update([
            'status_id' => Status::query()->where('code', 'QT_SENT')->value('id'),
        ]);
    }

    private function statusCode(string $table, int $id): string
    {
        $statusId = DB::table($table)->where('id', $id)->value('status_id');

        return Status::query()->whereKey($statusId)->value('code');
    }

    private function storeOpportunity(): TestResponse
    {
        return $this->api()->postJson('/api/opportunity', [
            'contact_id' => $this->contact->id,
            'name' => 'Enterprise deal',
            'currency_id' => $this->currency->id,
            'amount' => 15000,
            'user_id' => $this->actor->id,
            'status_id' => $this->statusId('OPP_PROSPECTING'),
        ])->assertCreated();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function storeQuote(string $statusCode, array $extra = []): TestResponse
    {
        return $this->api()->postJson('/api/quote', array_merge([
            'contact_id' => $this->contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $this->statusId($statusCode),
            'currency_id' => $this->currency->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ], $extra))->assertCreated();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function storeInvoice(string $statusCode, array $extra = []): TestResponse
    {
        return $this->api()->postJson('/api/invoice', array_merge([
            'contact_id' => $this->contact->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $this->statusId($statusCode),
            'currency_id' => $this->currency->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ], $extra))->assertCreated();
    }

    private function updateQuote(int $id, string $statusCode): TestResponse
    {
        return $this->api()->putJson("/api/quote/{$id}", [
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $this->statusId($statusCode),
            'currency_id' => $this->currency->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ]);
    }

    private function updateInvoice(int $id, string $statusCode): TestResponse
    {
        return $this->api()->putJson("/api/invoice/{$id}", [
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $this->statusId($statusCode),
            'currency_id' => $this->currency->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ]);
    }

    private function updateQuoteStatus(int $id, string $statusCode): TestResponse
    {
        return $this->api()->postJson("/api/quote/{$id}/status", [
            'status_id' => $this->statusId($statusCode),
        ]);
    }

    private function updateOpportunityStatus(int $id, string $statusCode): TestResponse
    {
        return $this->api()->postJson("/api/opportunity/{$id}/status", [
            'status_id' => $this->statusId($statusCode),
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
            'currency_id' => $this->currency->id,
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
