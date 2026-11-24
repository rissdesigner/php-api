<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SaleShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_requires_authentication(): void
    {
        $this->getJson('/api/sale/1')->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_view_a_sale(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $opportunity = $this->createOpportunity($actor, $contact, $mxn);
        $viewer = User::factory()->create(['role' => 'user']);

        $this->actingAsApi($viewer)
            ->getJson('/api/sale/'.$opportunity->json('data.sale_id'))
            ->assertForbidden();
    }

    public function test_show_returns_related_documents(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'name' => 'Northwind']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $opportunity = $this->createOpportunity($actor, $contact, $mxn);
        $saleId = $opportunity->json('data.sale_id');
        $quoteStatus = Status::query()->where('code', 'QT_SENT')->firstOrFail();
        $invoiceStatus = Status::query()->where('code', 'INV_OVERDUE')->firstOrFail();
        // Invoicing the quote accepts it and wins the opportunity.
        $acceptedStatus = Status::query()->where('code', 'QT_ACCEPTED')->firstOrFail();
        $opportunityStatus = Status::query()->where('code', 'OPP_WON')->firstOrFail();

        $quote = $this->actingAsApi($actor)->postJson('/api/quote', [
            'contact_id' => $contact->id,
            'sale_id' => $saleId,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $quoteStatus->id,
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated();

        $invoice = $this->actingAsApi($actor)->postJson('/api/invoice', [
            'contact_id' => $contact->id,
            'sale_id' => $saleId,
            'quote_id' => $quote->json('data.id'),
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $invoiceStatus->id,
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated();

        $payment = $this->actingAsApi($actor)->postJson('/api/payment', [
            'contact_id' => $contact->id,
            'invoice_id' => $invoice->json('data.id'),
            'status_id' => Status::query()->where('code', 'PAY_APPLIED')->value('id'),
            'payment_date' => now()->toDateString(),
            'amount' => 100,
            'currency_id' => $mxn->id,
            'payment_method_id' => PaymentMethod::query()->where('slug', 'transfer')->value('id'),
        ])->assertCreated();

        $other = $this->actingAsApi($actor)->postJson('/api/quote', [
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $quoteStatus->id,
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated();

        $viewer = User::factory()->create(['role' => 'user']);
        $this->grantPermission($viewer, 'GET_QUOTES');
        Sale::query()->whereKey($saleId)->update(['user_id' => $viewer->id]);

        $response = $this->actingAsApi($viewer)
            ->getJson('/api/sale/'.$saleId)
            ->assertOk()
            ->assertJsonPath('data.id', $saleId)
            ->assertJsonPath('data.slug', $opportunity->json('data.sale.slug'))
            ->assertJsonPath('data.contact_id', $contact->id)
            ->assertJsonPath('data.contact_name', 'Northwind')
            ->assertJsonPath('data.opportunity.id', $opportunity->json('data.id'))
            ->assertJsonPath('data.opportunity.slug', $opportunity->json('data.slug'))
            ->assertJsonPath('data.opportunity.name', 'Enterprise deal')
            ->assertJsonPath('data.opportunity.amount', '15000.00')
            ->assertJsonPath('data.opportunity.status.id', $opportunityStatus->id)
            ->assertJsonPath('data.opportunity.status.name', 'Won')
            ->assertJsonPath('data.opportunity.status.color', '#22C55E')
            ->assertJsonCount(1, 'data.quotes')
            ->assertJsonPath('data.quotes.0.id', $quote->json('data.id'))
            ->assertJsonPath('data.quotes.0.slug', $quote->json('data.slug'))
            ->assertJsonPath('data.quotes.0.sale_slug', $opportunity->json('data.sale.slug'))
            ->assertJsonPath('data.quotes.0.status.id', $acceptedStatus->id)
            ->assertJsonPath('data.quotes.0.status.name', 'Accepted')
            ->assertJsonPath('data.quotes.0.status.color', '#22C55E')
            ->assertJsonCount(1, 'data.invoices')
            ->assertJsonPath('data.invoices.0.id', $invoice->json('data.id'))
            ->assertJsonPath('data.invoices.0.slug', $invoice->json('data.slug'))
            ->assertJsonPath('data.invoices.0.quote_id', $quote->json('data.id'))
            ->assertJsonPath('data.invoices.0.status.id', $invoiceStatus->id)
            ->assertJsonPath('data.invoices.0.status.name', 'Overdue')
            ->assertJsonPath('data.invoices.0.status.color', '#F97316')
            ->assertJsonCount(1, 'data.payments')
            ->assertJsonPath('data.payments.0.id', $payment->json('data.id'))
            ->assertJsonPath('data.payments.0.slug', $payment->json('data.slug'))
            ->assertJsonPath('data.payments.0.invoice.slug', $invoice->json('data.slug'))
            ->assertJsonPath('data.payments.0.sale_slug', $opportunity->json('data.sale.slug'))
            ->assertJsonPath('data.payments.0.amount', '100.00')
            ->assertJsonPath('data.payments.0.status.code', 'PAY_APPLIED');

        $this->assertNotContains($other->json('data.id'), $response->json('data.quotes.*.id'));
    }

    private function createOpportunity(User $actor, Contact $contact, Currency $currency): TestResponse
    {
        return $this->actingAsApi($actor)->postJson('/api/opportunity', [
            'contact_id' => $contact->id,
            'name' => 'Enterprise deal',
            'currency_id' => $currency->id,
            'amount' => 15000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
        ])->assertCreated();
    }

    private function createProduct(Currency $currency): Product
    {
        $product = Product::query()->create([
            'type' => 'service',
            'name' => 'Consulting',
            'slug' => 'consulting-'.fake()->unique()->numerify('###'),
            'description' => 'Consulting service',
            'currency_id' => $currency->id,
            'price_unit' => 1000,
        ]);

        $product->taxes()->attach(
            Tax::query()->where('slug', 'iva_16')->value('id')
        );

        return $product;
    }

    private function actingAsApi(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
