<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Opportunity;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CompletedStatusLockTest extends TestCase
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

    public function test_completed_records_with_an_invoice_cannot_change_status(): void
    {
        [$opportunity, $quote] = $this->invoicedSale();

        $this->assertSame('OPP_WON', $opportunity->fresh()->status->code);
        $this->assertSame('QT_ACCEPTED', $quote->fresh()->status->code);
        $this->assertSame('CN_CLIENT', $this->contact->fresh()->status->code);

        $this->api()->postJson("/api/opportunity/{$opportunity->id}/status", ['status_id' => $this->statusId('OPP_NEGOTIATION')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The status cannot be changed while there is an active invoice.');

        $this->updateQuote($quote, 'QT_SENT')
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The status cannot be changed while there is an active invoice.');

        $this->api()->postJson("/api/contact/{$this->contact->id}/status", ['status_id' => $this->statusId('CN_LOST')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_id.0', 'The status of a registered client cannot be changed.');
    }

    public function test_records_that_are_not_completed_can_change_status(): void
    {
        [$opportunity, $quote] = $this->invoicedSale();
        $opportunity->update(['status_id' => $this->statusId('OPP_NEGOTIATION')]);
        $quote->update(['status_id' => $this->statusId('QT_SENT')]);
        $this->contact->update(['status_id' => $this->statusId('CN_QUALIFIED')]);

        $this->api()->postJson("/api/opportunity/{$opportunity->id}/status", ['status_id' => $this->statusId('OPP_PROPOSAL')])
            ->assertOk();
        $this->updateQuote($quote, 'QT_DRAFT')->assertOk();
        $this->api()->postJson("/api/contact/{$this->contact->id}/status", ['status_id' => $this->statusId('CN_LOST')])
            ->assertOk();
    }

    public function test_completed_contact_without_client_date_can_change_status(): void
    {
        $this->contact->update(['status_id' => $this->statusId('CN_CLIENT'), 'client_at' => null]);

        $this->api()->postJson("/api/contact/{$this->contact->id}/status", ['status_id' => $this->statusId('CN_LOST')])
            ->assertOk();
    }

    /**
     * @return array{Opportunity, Quote}
     */
    private function invoicedSale(): array
    {
        $saleId = $this->api()->postJson('/api/opportunity', [
            'contact_id' => $this->contact->id,
            'name' => 'Enterprise deal',
            'currency_id' => $this->mxn->id,
            'amount' => 1000,
            'user_id' => $this->actor->id,
            'status_id' => $this->statusId('OPP_PROSPECTING'),
        ])->assertCreated()->json('data.sale_id');

        $quoteId = $this->api()->postJson('/api/quote', [
            'contact_id' => $this->contact->id,
            'sale_id' => $saleId,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $this->statusId('QT_DRAFT'),
            'currency_id' => $this->mxn->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        $this->api()->postJson('/api/invoice', [
            'contact_id' => $this->contact->id,
            'sale_id' => $saleId,
            'quote_id' => $quoteId,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $this->statusId('INV_ISSUED'),
            'currency_id' => $this->mxn->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->assertCreated();

        return [
            Opportunity::query()->where('sale_id', $saleId)->firstOrFail(),
            Quote::query()->findOrFail($quoteId),
        ];
    }

    private function updateQuote(Quote $quote, string $status): TestResponse
    {
        return $this->api()->putJson("/api/quote/{$quote->id}", [
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $this->statusId($status),
            'currency_id' => $this->mxn->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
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
