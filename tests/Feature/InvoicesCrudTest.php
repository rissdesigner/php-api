<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\Product;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoicesCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_write_routes_require_authentication(): void
    {
        $this->postJson('/api/invoice', [])->assertUnauthorized();
        $this->putJson('/api/invoice/1', [])->assertUnauthorized();
        $this->deleteJson('/api/invoice/1')->assertUnauthorized();
    }

    public function test_it_creates_shows_updates_and_deletes_an_invoice(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $statusId = Status::query()->where('code', 'INV_DRAFT')->value('id');

        $create = $this->actingAsApi($actor)->postJson('/api/invoice', [
            'contact_id' => $contact->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $statusId,
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.total', '1160.00')
            ->assertJsonCount(1, 'data.items');

        $create->assertJsonPath('data.sale_id', $create->json('data.sale.id'))
            ->assertJsonPath('data.sale_slug', $create->json('data.sale.slug'));

        $invoiceId = $create->json('data.id');

        $this->actingAsApi($actor)
            ->getJson('/api/invoices?filter[id]='.$invoiceId)
            ->assertOk()
            ->assertJsonPath('data.0.sale_id', $create->json('data.sale_id'))
            ->assertJsonPath('data.0.sale_slug', $create->json('data.sale_slug'))
            ->assertJsonPath('data.0.sale.id', $create->json('data.sale.id'));

        $this->actingAsApi($actor)
            ->getJson("/api/invoice/{$invoiceId}")
            ->assertOk()
            ->assertJsonPath('data.slug', $create->json('data.slug'));

        $this->actingAsApi($actor)
            ->putJson("/api/invoice/{$invoiceId}", [
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(45)->toDateString(),
                'status_id' => Status::query()->where('code', 'INV_ISSUED')->value('id'),
                'currency_id' => $mxn->id,
                'items' => [['product_id' => $product->id, 'quantity' => 2]],
            ])
            ->assertOk()
            ->assertJsonPath('data.total', '2320.00');

        $this->actingAsApi($actor)
            ->deleteJson("/api/invoice/{$invoiceId}")
            ->assertOk();

        $this->assertSoftDeleted('invoices', ['id' => $invoiceId]);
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
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
