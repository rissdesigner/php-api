<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\Product;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class QuotesCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_write_routes_require_authentication(): void
    {
        $this->postJson('/api/quote', [])->assertUnauthorized();
        $this->postJson('/api/quote/1/clone')->assertUnauthorized();
        $this->putJson('/api/quote/1', [])->assertUnauthorized();
        $this->deleteJson('/api/quote/1')->assertUnauthorized();
    }

    public function test_it_creates_shows_updates_and_deletes_a_quote(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $statusId = Status::query()->where('code', 'QT_DRAFT')->value('id');

        $create = $this->actingAsApi($actor)->postJson('/api/quote', [
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $statusId,
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.total', '2320.00')
            ->assertJsonCount(1, 'data.items');

        $create->assertJsonPath('data.sale_id', $create->json('data.sale.id'))
            ->assertJsonPath('data.sale_slug', $create->json('data.sale.slug'));

        $quoteId = $create->json('data.id');

        $this->actingAsApi($actor)
            ->getJson('/api/quotes?filter[id]='.$quoteId)
            ->assertOk()
            ->assertJsonPath('data.0.sale_id', $create->json('data.sale_id'))
            ->assertJsonPath('data.0.sale_slug', $create->json('data.sale_slug'))
            ->assertJsonPath('data.0.sale.id', $create->json('data.sale.id'))
            ->assertJsonPath('data.0.sale.user', $actor->only(['id', 'name', 'login']));

        $this->actingAsApi($actor)
            ->getJson("/api/quote/{$quoteId}")
            ->assertOk()
            ->assertJsonPath('data.slug', $create->json('data.slug'))
            ->assertJsonPath('data.opportunity', null);

        $this->actingAsApi($actor)
            ->putJson("/api/quote/{$quoteId}", [
                'expiration_date' => now()->addDays(30)->toDateString(),
                'status_id' => $statusId,
                'currency_id' => $mxn->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertOk()
            ->assertJsonPath('data.total', '1160.00')
            ->assertJsonCount(1, 'data.items');

        $this->actingAsApi($actor)
            ->deleteJson("/api/quote/{$quoteId}", ['reason' => 'Duplicated record'])
            ->assertOk();

        $this->assertSoftDeleted('quotes', ['id' => $quoteId]);
    }

    public function test_show_includes_the_related_opportunity(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $quoteStatusId = Status::query()->where('code', 'QT_DRAFT')->value('id');
        $opportunityStatusId = Status::query()->where('code', 'OPP_PROSPECTING')->value('id');

        $opportunity = $this->actingAsApi($actor)->postJson('/api/opportunity', [
            'contact_id' => $contact->id,
            'name' => 'Enterprise deal',
            'currency_id' => $mxn->id,
            'amount' => 15000,
            'user_id' => $actor->id,
            'status_id' => $opportunityStatusId,
            'score' => 4,
        ])->assertCreated();

        $quote = $this->storeQuote($actor, $contact, $mxn, $product, $quoteStatusId, [
            'sale_id' => $opportunity->json('data.sale_id'),
        ]);

        $this->actingAsApi($actor)
            ->getJson('/api/quote/'.$quote->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.opportunity.id', $opportunity->json('data.id'))
            ->assertJsonPath('data.opportunity.slug', $opportunity->json('data.slug'))
            ->assertJsonPath('data.opportunity.name', 'Enterprise deal')
            ->assertJsonPath('data.opportunity.amount', '15000.00')
            ->assertJsonPath('data.opportunity.score', 4)
            ->assertJsonPath('data.opportunity.sale_id', $opportunity->json('data.sale_id'))
            ->assertJsonPath('data.opportunity.sale_slug', $opportunity->json('data.sale.slug'))
            ->assertJsonPath('data.opportunity.contact_name', $contact->name)
            ->assertJsonPath('data.opportunity.status.id', $opportunityStatusId)
            ->assertJsonPath('data.opportunity.currency.id', $mxn->id);
    }

    public function test_index_filters_by_contact_sale_status_and_parent_quote(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $northwind = Contact::factory()->create([
            'user_id' => $actor->id,
            'name' => 'Northwind Filters',
        ]);
        $other = Contact::factory()->create([
            'user_id' => $actor->id,
            'name' => 'Other Buyer',
        ]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $draftId = Status::query()->where('code', 'QT_DRAFT')->value('id');
        $sentId = Status::query()->where('code', 'QT_SENT')->value('id');
        $acceptedId = Status::query()->where('code', 'QT_ACCEPTED')->value('id');

        $parent = $this->storeQuote($actor, $northwind, $mxn, $product, $draftId);
        $parentId = $parent->json('data.id');
        $parentSlug = $parent->json('data.slug');
        $saleSlug = $parent->json('data.sale_slug');

        $child = $this->storeQuote($actor, $northwind, $mxn, $product, $sentId, [
            'sale_id' => $parent->json('data.sale_id'),
            'parent_quote_id' => $parentId,
        ]);
        $otherQuote = $this->storeQuote($actor, $other, $mxn, $product, $acceptedId);

        $this->actingAsApi($actor)
            ->getJson('/api/quotes?filter[contact_name]=Northwind')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.contact_name', 'Northwind Filters')
            ->assertJsonPath('data.0.created_by', $actor->id)
            ->assertJsonPath('data.0.created_by_user.id', $actor->id)
            ->assertJsonPath('data.0.created_by_user.name', $actor->name)
            ->assertJsonPath('data.0.created_by_user.login', $actor->login);

        $saleFiltered = $this->actingAsApi($actor)
            ->getJson('/api/quotes?filter[sale_slug]='.$saleSlug)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $saleIds = collect($saleFiltered->json('data'))->pluck('id');
        $this->assertTrue($saleIds->contains($parentId));
        $this->assertFalse($saleIds->contains($otherQuote->json('data.id')));

        $this->actingAsApi($actor)
            ->getJson('/api/quotes?filter[parent_quote_slug]='.$parentSlug)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $child->json('data.id'))
            ->assertJsonPath('data.0.parent_quote_slug', $parentSlug);

        $statusFiltered = $this->actingAsApi($actor)
            ->getJson('/api/quotes?filter[status_id]='.$draftId.','.$sentId)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $statusIds = collect($statusFiltered->json('data'))->pluck('id');
        $this->assertTrue($statusIds->contains($parentId));
        $this->assertTrue($statusIds->contains($child->json('data.id')));
        $this->assertFalse($statusIds->contains($otherQuote->json('data.id')));
    }

    public function test_index_filters_subtotal_by_partial_amount(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $draftId = Status::query()->where('code', 'QT_DRAFT')->value('id');
        $matching = $this->createProduct($mxn, '35');
        $other = $this->createProduct($mxn, '10');

        $match = $this->storeQuote($actor, $contact, $mxn, $matching, $draftId);
        $this->storeQuote($actor, $contact, $mxn, $other, $draftId);

        $this->actingAsApi($actor)
            ->getJson('/api/quotes?filter[subtotal]=35')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->json('data.id'))
            ->assertJsonPath('data.0.subtotal', '35.00');
    }

    public function test_show_includes_related_invoices(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $quoteStatusId = Status::query()->where('code', 'QT_DRAFT')->value('id');
        $invoiceStatusId = Status::query()->where('code', 'INV_DRAFT')->value('id');

        $quote = $this->storeQuote($actor, $contact, $mxn, $product, $quoteStatusId);
        $quoteId = $quote->json('data.id');

        $this->actingAsApi($actor)
            ->getJson("/api/quote/{$quoteId}")
            ->assertOk()
            ->assertJsonCount(0, 'data.invoices');

        $invoice = $this->actingAsApi($actor)->postJson('/api/invoice', [
            'contact_id' => $contact->id,
            'sale_id' => $quote->json('data.sale_id'),
            'quote_id' => $quoteId,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $invoiceStatusId,
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $invoice->assertCreated();

        $this->actingAsApi($actor)
            ->getJson("/api/quote/{$quoteId}")
            ->assertOk()
            ->assertJsonCount(1, 'data.invoices')
            ->assertJsonPath('data.invoices.0.id', $invoice->json('data.id'))
            ->assertJsonPath('data.invoices.0.slug', $invoice->json('data.slug'));
    }

    public function test_store_and_update_accept_custom_item_taxes(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn, '10');
        $statusId = Status::query()->where('code', 'QT_DRAFT')->value('id');
        $iva16 = Tax::query()->where('slug', 'iva_16')->firstOrFail();
        $iva0 = Tax::query()->where('slug', 'iva_0')->firstOrFail();

        $create = $this->actingAsApi($actor)->postJson('/api/quote', [
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $statusId,
            'currency_id' => $mxn->id,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'unit_price' => 10,
                'description' => 'Office Cleaning',
                'position' => 1,
                'tax_ids' => [$iva0->id],
            ]],
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.tax', '0.00')
            ->assertJsonPath('data.total', '20.00')
            ->assertJsonCount(1, 'data.items.0.taxes')
            ->assertJsonPath('data.items.0.taxes.0.tax_id', $iva0->id);

        $quoteId = $create->json('data.id');

        $this->actingAsApi($actor)
            ->putJson("/api/quote/{$quoteId}", [
                'expiration_date' => now()->addDays(15)->toDateString(),
                'status_id' => $statusId,
                'currency_id' => $mxn->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 10,
                    'tax_ids' => [$iva16->id, $iva0->id],
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.tax', '3.20')
            ->assertJsonCount(2, 'data.items.0.taxes')
            ->assertJsonPath('data.items.0.taxes.0.tax_id', $iva16->id)
            ->assertJsonPath('data.items.0.taxes.1.tax_id', $iva0->id);

        $this->actingAsApi($actor)
            ->putJson("/api/quote/{$quoteId}", [
                'expiration_date' => now()->addDays(15)->toDateString(),
                'status_id' => $statusId,
                'currency_id' => $mxn->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 10,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.tax', '3.20')
            ->assertJsonCount(1, 'data.items.0.taxes')
            ->assertJsonPath('data.items.0.taxes.0.tax_id', $iva16->id);

        $this->actingAsApi($actor)
            ->postJson('/api/quote', [
                'contact_id' => $contact->id,
                'expiration_date' => now()->addDays(15)->toDateString(),
                'status_id' => $statusId,
                'currency_id' => $mxn->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'unit_price' => 10,
                    'tax_ids' => [999999],
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.tax_ids.0']);
    }

    public function test_fixed_taxes_charge_their_rate_per_unit(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn, '10');
        $statusId = Status::query()->where('code', 'QT_DRAFT')->value('id');
        $iva16 = Tax::query()->where('slug', 'iva_16')->firstOrFail();
        $fixed = Tax::query()->create([
            'slug' => 'fixed_fee',
            'name' => 'Fixed fee',
            'name_spanish' => 'Cuota fija',
            'type' => 'fixed',
            'rate' => '2.5',
            'country_id' => $iva16->country_id,
        ]);

        $this->actingAsApi($actor)->postJson('/api/quote', [
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $statusId,
            'currency_id' => $mxn->id,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 3,
                'unit_price' => 10,
                'tax_ids' => [$fixed->id, $iva16->id],
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.subtotal', '30.00')
            ->assertJsonPath('data.items.0.taxes.0.tax_amount', '7.50')
            ->assertJsonPath('data.items.0.taxes.1.tax_amount', '4.80')
            ->assertJsonPath('data.tax', '12.30')
            ->assertJsonPath('data.total', '42.30');
    }

    public function test_discount_permission_is_required_to_save_a_discount(): void
    {
        $actor = User::factory()->create(['role' => 'user']);
        $this->grantPermission($actor, 'POST_QUOTE', 'PUT_QUOTE_ID');
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn, '10');
        $statusId = Status::query()->where('code', 'QT_DRAFT')->value('id');
        $payload = [
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $statusId,
            'currency_id' => $mxn->id,
            'discount' => 50,
            'discount_type' => 'percentage',
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'discount' => 1,
                'discount_type' => 'fixed',
            ]],
        ];

        $this->actingAsApi($actor)
            ->postJson('/api/quote', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['discount', 'discount_type', 'items.0.discount']);

        unset($payload['discount'], $payload['discount_type']);
        $payload['items'][0]['discount'] = 0;

        $created = $this->actingAsApi($actor)
            ->postJson('/api/quote', $payload)
            ->assertCreated()
            ->assertJsonPath('data.discount', '0.00')
            ->assertJsonPath('data.subtotal', '20.00')
            ->assertJsonPath('data.tax', '3.20')
            ->assertJsonPath('data.total', '23.20');

        $payload['items'][0]['discount'] = 1;
        unset($payload['contact_id']);

        $this->actingAsApi($actor)
            ->putJson('/api/quote/'.$created->json('data.id'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.discount']);

        $this->grantPermission($actor, 'QUOTE_APPLY_DISCOUNT');

        $this->actingAsApi($actor)
            ->putJson('/api/quote/'.$created->json('data.id'), $payload)
            ->assertOk()
            ->assertJsonPath('data.discount', '1.00')
            ->assertJsonPath('data.subtotal', '20.00')
            ->assertJsonPath('data.tax', '3.04')
            ->assertJsonPath('data.total', '22.04')
            ->assertJsonPath('data.items.0.discount', '1.00');
    }

    public function test_price_permission_is_required_to_change_the_unit_price(): void
    {
        $actor = User::factory()->create(['role' => 'user']);
        $this->grantPermission($actor, 'POST_QUOTE');
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn, '10');
        $statusId = Status::query()->where('code', 'QT_DRAFT')->value('id');
        $payload = [
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $statusId,
            'currency_id' => $mxn->id,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_price' => 12,
            ]],
        ];

        $this->actingAsApi($actor)
            ->postJson('/api/quote', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.unit_price']);

        $payload['items'][0]['unit_price'] = 10;

        $this->actingAsApi($actor)
            ->postJson('/api/quote', $payload)
            ->assertCreated()
            ->assertJsonPath('data.items.0.unit_price', '10.00');

        $this->grantPermission($actor, 'QUOTE_EDIT_PRICE');
        $payload['items'][0]['unit_price'] = 12;

        $this->actingAsApi($actor)
            ->postJson('/api/quote', $payload)
            ->assertCreated()
            ->assertJsonPath('data.items.0.unit_price', '12.00');
    }

    public function test_clone_creates_an_exact_copy_linked_to_the_origin(): void
    {
        $author = User::factory()->create(['role' => 'admin']);
        $cloner = User::factory()->create(['role' => 'user']);
        $this->grantPermission($cloner, 'POST_QUOTE_ID_CLONE');
        $contact = Contact::factory()->create(['user_id' => $author->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn, '10');
        $statusId = Status::query()->where('code', 'QT_SENT')->value('id');
        $iva0 = Tax::query()->where('slug', 'iva_0')->firstOrFail();

        $source = $this->actingAsApi($author)->postJson('/api/quote', [
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(20)->toDateString(),
            'status_id' => $statusId,
            'currency_id' => $mxn->id,
            'notes' => 'Copy me',
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'unit_price' => 15,
                'description' => 'Office Cleaning',
                'position' => 1,
                'discount' => 1,
                'discount_type' => 'fixed',
                'tax_ids' => [$iva0->id],
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.discount', '1.00')
            ->assertJsonPath('data.subtotal', '30.00')
            ->assertJsonPath('data.total', '29.00');

        $sourceId = $source->json('data.id');
        $blocked = User::factory()->create(['role' => 'user']);

        $this->actingAsApi($blocked)
            ->postJson("/api/quote/{$sourceId}/clone")
            ->assertForbidden();

        $copy = $this->actingAsApi($cloner)
            ->postJson("/api/quote/{$sourceId}/clone")
            ->assertCreated();

        $copy->assertJsonPath('data.parent_quote_id', $sourceId)
            ->assertJsonPath('data.sale_id', $source->json('data.sale_id'))
            ->assertJsonPath('data.contact_id', $contact->id)
            ->assertJsonPath('data.status.code', 'QT_DRAFT')
            ->assertJsonPath('data.currency_id', $mxn->id)
            ->assertJsonPath('data.notes', 'Copy me')
            ->assertJsonPath('data.discount', $source->json('data.discount'))
            ->assertJsonPath('data.subtotal', $source->json('data.subtotal'))
            ->assertJsonPath('data.tax', $source->json('data.tax'))
            ->assertJsonPath('data.total', $source->json('data.total'))
            ->assertJsonPath('data.created_by', $cloner->id)
            ->assertJsonPath('data.items.0.product_id', $product->id)
            ->assertJsonPath('data.items.0.quantity', $source->json('data.items.0.quantity'))
            ->assertJsonPath('data.items.0.unit_price', '15.00')
            ->assertJsonPath('data.items.0.description', 'Office Cleaning')
            ->assertJsonPath('data.items.0.discount', '1.00')
            ->assertJsonPath('data.items.0.taxes.0.tax_id', $iva0->id);

        $this->assertNotSame($sourceId, $copy->json('data.id'));
        $this->assertNotSame($source->json('data.slug'), $copy->json('data.slug'));

        $this->assertDatabaseHas('quotes', [
            'id' => $sourceId,
            'parent_quote_id' => null,
        ]);
    }

    public function test_it_rejects_a_unit_price_below_the_catalog_price(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn, '10');
        $statusId = Status::query()->where('code', 'QT_DRAFT')->value('id');

        $payload = [
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $statusId,
            'currency_id' => $mxn->id,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'unit_price' => 9.99,
            ]],
        ];

        $this->actingAsApi($actor)
            ->postJson('/api/quote', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.unit_price']);

        $payload['items'][0]['unit_price'] = 10;
        $payload['items'][0]['discount'] = 100;
        $payload['items'][0]['discount_type'] = 'percentage';

        $this->actingAsApi($actor)
            ->postJson('/api/quote', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.discount']);

        $payload['items'][0]['discount'] = 20;
        $payload['items'][0]['discount_type'] = 'fixed';

        $this->actingAsApi($actor)
            ->postJson('/api/quote', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.discount']);

        $payload['items'][0]['quantity'] = 0;

        $this->actingAsApi($actor)
            ->postJson('/api/quote', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.quantity']);
    }

    private function createProduct(Currency $currency, string $price = '1000'): Product
    {
        $product = Product::query()->create([
            'type' => 'service',
            'name' => 'Consulting',
            'slug' => 'consulting-'.fake()->unique()->numerify('###'),
            'description' => 'Consulting service',
            'currency_id' => $currency->id,
            'price_unit' => $price,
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

    /**
     * @param  array<string, mixed>  $extra
     */
    private function storeQuote(User $actor, Contact $contact, Currency $currency, Product $product, int $statusId, array $extra = []): TestResponse
    {
        return $this->actingAsApi($actor)->postJson('/api/quote', array_merge([
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => $statusId,
            'currency_id' => $currency->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $extra))->assertCreated();
    }
}
