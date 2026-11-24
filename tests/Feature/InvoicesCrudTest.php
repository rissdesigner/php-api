<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceAttachment;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use App\Services\OpportunityService;
use App\Services\QuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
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
            ->assertJsonPath('data.0.sale.id', $create->json('data.sale.id'))
            ->assertJsonPath('data.0.sale.user', $actor->only(['id', 'name', 'login']));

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
            ->deleteJson("/api/invoice/{$invoiceId}", ['reason' => 'Duplicated record'])
            ->assertOk();

        $this->assertSoftDeleted('invoices', ['id' => $invoiceId]);
    }

    public function test_index_includes_quote_and_creator_and_supports_filters(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'name' => 'Ana', 'login' => 'ana']);
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'name' => 'Globex Corp']);
        $other = Contact::factory()->create(['user_id' => $actor->id, 'name' => 'Initech']);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $draftId = Status::query()->where('code', 'INV_DRAFT')->value('id');
        $issuedId = Status::query()->where('code', 'INV_ISSUED')->value('id');
        $quote = $this->createQuote($actor, $contact, $mxn, $product);

        $withQuote = $this->storeInvoice($actor, $contact, $mxn, $product, $draftId, [
            'sale_id' => $quote->sale_id,
            'quote_id' => $quote->id,
            'invoice_date' => '2026-01-01',
            'due_date' => '2026-01-15',
        ])->assertCreated();
        $issued = $this->storeInvoice($actor, $other, $mxn, $product, $issuedId, [
            'invoice_date' => '2026-01-01',
            'due_date' => '2026-02-15',
        ])->assertCreated();
        $this->storeInvoice($actor, $other, $mxn, $product, Status::query()->where('code', 'INV_PAID')->value('id'), [
            'invoice_date' => '2026-03-01',
            'due_date' => '2026-03-31',
        ])->assertCreated();

        $this->actingAsApi($actor)
            ->getJson('/api/invoices?filter[id]='.$withQuote->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.0.quote_slug', $quote->slug)
            ->assertJsonPath('data.0.created_by', $actor->id)
            ->assertJsonPath('data.0.created_by_user', ['id' => $actor->id, 'name' => 'Ana', 'login' => 'ana']);

        $this->assertListIds($actor, 'filter[contact_name]=globex', [$withQuote->json('data.id')]);
        $this->assertListIds($actor, 'filter[quote_slug]='.$quote->slug, [$withQuote->json('data.id')]);
        $this->assertListIds($actor, "filter[status_id]={$draftId},{$issuedId}&filter[invoice_date]=2026-01-01", [
            $withQuote->json('data.id'),
            $issued->json('data.id'),
        ]);
        $this->assertListIds($actor, 'filter[due_date]=2026-01-01,2026-01-31', [$withQuote->json('data.id')]);
        $this->assertListIds($actor, 'filter[total]=1160&filter[due_date]=2026-02-15', [$issued->json('data.id')]);

        $this->actingAsApi($actor)
            ->getJson('/api/invoices?sort=-discount')
            ->assertOk();
    }

    public function test_detail_includes_quote_sale_opportunity_and_attachments(): void
    {
        Storage::fake('public');
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $opportunity = app(OpportunityService::class)->create([
            'contact_id' => $contact->id,
            'name' => 'New deal',
            'currency_id' => $mxn->id,
            'amount' => 10000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
        ], $actor);
        $quote = $this->createQuote($actor, $contact, $mxn, $product, $opportunity->sale_id);

        $invoiceId = $this->storeInvoice($actor, $contact, $mxn, $product, Status::query()->where('code', 'INV_DRAFT')->value('id'), [
            'sale_id' => $opportunity->sale_id,
            'quote_id' => $quote->id,
        ])->assertCreated()->json('data.id');

        $this->actingAsApi($actor)
            ->post("/api/invoice/{$invoiceId}/attachment", [
                'file' => UploadedFile::fake()->create('cfdi.pdf', 100, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $this->actingAsApi($actor)
            ->getJson("/api/invoice/{$invoiceId}")
            ->assertOk()
            ->assertJsonPath('data.quote.id', $quote->id)
            ->assertJsonPath('data.quote.slug', $quote->slug)
            ->assertJsonPath('data.sale.id', $opportunity->sale_id)
            ->assertJsonPath('data.sale.opportunity', ['id' => $opportunity->id, 'slug' => $opportunity->slug])
            ->assertJsonPath('data.sale.user', $actor->only(['id', 'name', 'login']))
            ->assertJsonPath('data.attachments.0.original_name', 'cfdi.pdf')
            ->assertJsonPath('data.attachments.0.created_by_user.id', $actor->id);
    }

    public function test_it_uploads_validates_and_deletes_attachments(): void
    {
        Storage::fake('public');
        $actor = User::factory()->create(['role' => 'admin']);
        $invoice = $this->createInvoice($actor);
        $otherInvoice = $this->createInvoice($actor);

        $pdf = $this->uploadAttachment($actor, $invoice, UploadedFile::fake()->create('cfdi.pdf', 100, 'application/pdf'))
            ->assertOk()
            ->assertJsonCount(1, 'data.attachments')
            ->assertJsonPath('data.attachments.0.original_name', 'cfdi.pdf')
            ->assertJsonPath('data.attachments.0.created_by_user.login', $actor->login);
        Storage::disk('public')->assertExists($pdf->json('data.attachments.0.path'));
        $this->assertStringStartsWith("invoices/{$invoice->id}/", $pdf->json('data.attachments.0.path'));

        $this->uploadAttachment($actor, $invoice, UploadedFile::fake()->createWithContent(
            'cfdi.xml',
            '<?xml version="1.0" encoding="UTF-8"?><cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4"/>'
        ))
            ->assertOk()
            ->assertJsonCount(2, 'data.attachments');

        $this->uploadAttachment($actor, $invoice, UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->uploadAttachment($actor, $invoice, UploadedFile::fake()->create('big.pdf', 5121, 'application/pdf'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $attachmentId = $pdf->json('data.attachments.0.id');

        $this->actingAsApi($actor)
            ->deleteJson("/api/invoice/{$otherInvoice->id}/attachment/{$attachmentId}")
            ->assertNotFound();

        $this->actingAsApi($actor)
            ->deleteJson("/api/invoice/{$invoice->id}/attachment/{$attachmentId}")
            ->assertOk()
            ->assertJsonCount(1, 'data.attachments');

        $this->assertSoftDeleted(InvoiceAttachment::class, ['id' => $attachmentId]);
    }

    public function test_attachment_routes_require_invoice_update_permission(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $invoice = $this->createInvoice($admin);
        $actor = User::factory()->create(['role' => 'user']);
        $file = UploadedFile::fake()->create('cfdi.pdf', 10, 'application/pdf');

        $this->uploadAttachment($actor, $invoice, $file)->assertForbidden();

        $this->grantPermission($actor, 'PUT_INVOICE_ID');

        $this->uploadAttachment($actor, $invoice, $file)->assertOk();
    }

    public function test_line_price_and_discount_require_quote_permissions(): void
    {
        $actor = User::factory()->create(['role' => 'user']);
        $this->grantPermission($actor, 'POST_INVOICE');
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $statusId = Status::query()->where('code', 'INV_DRAFT')->value('id');
        $store = fn (array $item, array $extra = []) => $this->storeInvoice($actor, $contact, $mxn, $product, $statusId, array_merge([
            'items' => [array_merge(['product_id' => $product->id, 'quantity' => 1], $item)],
        ], $extra));

        $store(['unit_price' => 1200])->assertJsonValidationErrors(['items.0.unit_price']);
        $store(['discount' => 1])->assertJsonValidationErrors(['items.0.discount']);
        $store([], ['discount' => 50, 'discount_type' => 'percentage'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['discount', 'discount_type']);
        $store(['unit_price' => 1000])->assertCreated();

        $this->grantPermission($actor, 'PUT_INVOICE_ID', 'QUOTE_EDIT_PRICE', 'QUOTE_APPLY_DISCOUNT');

        $store(['unit_price' => 900])->assertJsonValidationErrors(['items.0.unit_price']);
        $store(['discount' => 100, 'discount_type' => 'percentage'])->assertJsonValidationErrors(['items.0.discount']);
        $store(['discount' => 1000, 'discount_type' => 'fixed'])->assertJsonValidationErrors(['items.0.discount']);
        $created = $store([
            'unit_price' => 1200,
            'discount' => 10,
            'discount_type' => 'percentage',
        ])
            ->assertCreated()
            ->assertJsonPath('data.items.0.unit_price', '1200.00')
            ->assertJsonPath('data.discount', '120.00')
            ->assertJsonPath('data.subtotal', '1200.00')
            ->assertJsonPath('data.tax', '172.80')
            ->assertJsonPath('data.total', '1252.80');

        $this->actingAsApi($actor)
            ->putJson('/api/invoice/'.$created->json('data.id'), [
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'status_id' => $statusId,
                'currency_id' => $mxn->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'unit_price' => 1200,
                    'discount' => 10,
                    'discount_type' => 'percentage',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.discount', '120.00')
            ->assertJsonPath('data.total', '1252.80');
    }

    /**
     * @param  list<int>  $expected
     */
    private function assertListIds(User $actor, string $query, array $expected): void
    {
        $ids = $this->actingAsApi($actor)
            ->getJson('/api/invoices?'.$query)
            ->assertOk()
            ->json('data.*.id');

        sort($ids);
        sort($expected);
        $this->assertSame($expected, $ids, $query);
    }

    private function uploadAttachment(User $actor, Invoice $invoice, UploadedFile $file): TestResponse
    {
        return $this->actingAsApi($actor)->post(
            "/api/invoice/{$invoice->id}/attachment",
            ['file' => $file],
            ['Accept' => 'application/json']
        );
    }

    private function createInvoice(User $actor): Invoice
    {
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $id = $this->storeInvoice($actor, $contact, $mxn, $this->createProduct($mxn), Status::query()->where('code', 'INV_DRAFT')->value('id'))
            ->assertCreated()
            ->json('data.id');

        return Invoice::query()->findOrFail($id);
    }

    private function createQuote(User $actor, Contact $contact, Currency $currency, Product $product, ?int $saleId = null): Quote
    {
        return app(QuoteService::class)->create(array_filter([
            'contact_id' => $contact->id,
            'sale_id' => $saleId,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
            'currency_id' => $currency->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]), $actor);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function storeInvoice(User $actor, Contact $contact, Currency $currency, Product $product, int $statusId, array $extra = []): TestResponse
    {
        return $this->actingAsApi($actor)->postJson('/api/invoice', array_merge([
            'contact_id' => $contact->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => $statusId,
            'currency_id' => $currency->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $extra));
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
