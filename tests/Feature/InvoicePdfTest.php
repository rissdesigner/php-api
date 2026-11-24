<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use App\Services\DocumentPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class InvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    private const LOAD = [
        'sale.user.company.address.state',
        'sale.user.company.address.country',
        'contact.companyContact',
        'contact.mainPhone',
        'contact.mainAddress.state',
        'contact.mainAddress.country',
        'currency',
        'quote:id,slug',
        'status',
        'items.product',
        'items.taxes.tax',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_it_returns_an_inline_pdf_and_stores_the_file(): void
    {
        [$invoice] = $this->createInvoiceViaApi();

        $response = $this->pdfResponse($invoice);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="'.$invoice->slug.'.pdf"');

        $this->assertStringStartsWith('%PDF', $response->getContent() ?? '');
        Storage::disk('local')->assertExists('documents/invoices/'.$invoice->slug.'.pdf');
    }

    public function test_regeneration_overwrites_the_stored_pdf(): void
    {
        [$invoice, $actor] = $this->createInvoiceViaApi(extra: ['notes' => 'Version one']);

        $this->pdfResponse($invoice);
        $first = Storage::disk('local')->get('documents/invoices/'.$invoice->slug.'.pdf');

        $this->actingAsApi($actor)->putJson('/api/invoice/'.$invoice->id, [
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => Status::query()->where('code', 'INV_ISSUED')->value('id'),
            'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
            'notes' => 'Version two',
            'items' => [['product_id' => $invoice->items()->value('product_id'), 'quantity' => 1]],
        ])->assertOk();

        $invoice->refresh();
        $this->pdfResponse($invoice);

        $second = Storage::disk('local')->get('documents/invoices/'.$invoice->slug.'.pdf');
        $this->assertNotSame($first, $second);
        $this->assertStringContainsString('Version two', $this->pdfText($second));
    }

    public function test_pdf_shows_the_sellers_company_not_the_authenticated_users_company(): void
    {
        $sellerCompany = Company::factory()->create(['name' => 'Seller Corp']);
        $otherCompany = Company::factory()->create(['name' => 'Other Corp']);
        $seller = User::factory()->create(['company_id' => $sellerCompany->id, 'role' => 'user']);
        $admin = User::factory()->create(['company_id' => $otherCompany->id, 'role' => 'admin']);
        $this->grantPermission($seller, 'GET_INVOICES', 'POST_INVOICE');

        $contact = Contact::factory()->create(['user_id' => $seller->id]);
        [$invoice] = $this->createInvoiceViaApi(contact: $contact, actor: $seller);

        $text = $this->pdfText($this->pdfResponse($invoice)->getContent() ?? '');

        $this->assertStringContainsString('Seller Corp', $text);
        $this->assertStringNotContainsString('Other Corp', $text);
    }

    public function test_pdf_contains_folio_dates_and_quote_reference_when_present(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'company_id' => Company::factory()->create()->id]);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);

        [$quote] = $this->createQuoteForContact($actor, $contact, $product);
        [$invoice] = $this->createInvoiceViaApi(
            contact: $contact,
            actor: $actor,
            product: $product,
            extra: ['quote_id' => $quote->id, 'sale_id' => $quote->sale_id],
        );

        $text = $this->pdfText($this->pdfResponse($invoice)->getContent() ?? '');

        $this->assertStringContainsString($invoice->slug, $text);
        $this->assertStringContainsString($quote->slug, $text);

        [$standalone] = $this->createInvoiceViaApi(contact: $contact, actor: $actor, product: $product);
        $standaloneText = $this->pdfText($this->pdfResponse($standalone)->getContent() ?? '');
        $this->assertStringNotContainsString($quote->slug, $standaloneText);
    }

    public function test_after_total_rows_match_paid_amount_and_balance(): void
    {
        [$invoice, $actor] = $this->createInvoiceViaApi();
        $this->grantPermission($actor, 'POST_PAYMENT');

        $this->actingAsApi($actor)->postJson('/api/payment', [
            'contact_id' => $invoice->contact_id,
            'invoice_id' => $invoice->id,
            'status_id' => Status::query()->where('code', 'PAY_APPLIED')->value('id'),
            'payment_date' => now()->toDateString(),
            'amount' => 500,
            'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
            'payment_method_id' => PaymentMethod::query()->where('slug', 'transfer')->value('id'),
        ])->assertCreated();

        $usd = Currency::query()->where('slug', 'USD')->firstOrFail();
        $this->actingAsApi($actor)->postJson('/api/payment', [
            'contact_id' => $invoice->contact_id,
            'invoice_id' => $invoice->id,
            'status_id' => Status::query()->where('code', 'PAY_APPLIED')->value('id'),
            'payment_date' => now()->toDateString(),
            'amount' => 30,
            'currency_id' => $usd->id,
            'payment_method_id' => PaymentMethod::query()->where('slug', 'transfer')->value('id'),
        ])->assertCreated();

        $invoice = Invoice::query()->with(self::LOAD)->withPaidAmount()->findOrFail($invoice->id);
        $data = app(DocumentPdfService::class)->invoiceData($invoice);

        $this->assertCount(2, $data['after_total']);
        $paidFormatted = number_format((float) $invoice->paidAmount(), 2, '.', ',').' MXN';
        $balanceFormatted = number_format((float) $invoice->balance(), 2, '.', ',').' MXN';
        $this->assertSame($paidFormatted, $data['after_total'][0]['amount']);
        $this->assertSame($balanceFormatted, $data['after_total'][1]['amount']);

        [$unpaid] = $this->createInvoiceViaApi();
        $unpaidData = app(DocumentPdfService::class)->invoiceData(
            Invoice::query()->with(self::LOAD)->withPaidAmount()->findOrFail($unpaid->id)
        );
        $this->assertSame([], $unpaidData['after_total']);
    }

    public function test_invoice_badge_follows_lifecycle_and_paid_at(): void
    {
        [$paid] = $this->createInvoiceViaApi(status: 'INV_ISSUED');
        $paid->update(['paid_at' => now()]);
        $paidData = app(DocumentPdfService::class)->invoiceData($this->reloadInvoice($paid));
        $this->assertSame('Paid', $paidData['badge']['text']);
        $this->assertSame('paid', $paidData['badge']['tone']);

        [$cancelled] = $this->createInvoiceViaApi(status: 'INV_CANCELLED');
        $cancelledData = app(DocumentPdfService::class)->invoiceData($this->reloadInvoice($cancelled));
        $this->assertSame('Cancelled', $cancelledData['badge']['text']);
        $this->assertSame('cancel', $cancelledData['badge']['tone']);

        [$draft] = $this->createInvoiceViaApi(status: 'INV_DRAFT');
        $draftData = app(DocumentPdfService::class)->invoiceData($this->reloadInvoice($draft));
        $this->assertSame('Draft', $draftData['badge']['text']);
        $this->assertSame('draft', $draftData['badge']['tone']);

        [$active] = $this->createInvoiceViaApi(status: 'INV_ISSUED');
        $activeData = app(DocumentPdfService::class)->invoiceData($this->reloadInvoice($active));
        $this->assertNull($activeData['badge']);
    }

    public function test_exchange_note_appears_only_for_non_mxn_invoices(): void
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $usd = Currency::query()->where('slug', 'USD')->firstOrFail();
        $product = $this->createProduct($mxn);

        [$mxnInvoice] = $this->createInvoiceViaApi(product: $product);
        $mxnData = app(DocumentPdfService::class)->invoiceData($this->reloadInvoice($mxnInvoice));
        $this->assertNull($mxnData['exchange_note']);

        $actor = User::factory()->create(['role' => 'admin', 'company_id' => Company::factory()->create()->id]);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $usdProduct = Product::query()->create([
            'type' => 'service',
            'name' => 'USD svc',
            'slug' => 'usd-svc-'.fake()->unique()->numerify('###'),
            'description' => 'USD',
            'currency_id' => $usd->id,
            'price_unit' => 100,
        ]);
        $usdProduct->taxes()->attach(Tax::query()->where('slug', 'iva_16')->value('id'));

        [$usdInvoice] = $this->createInvoiceViaApi(
            contact: $contact,
            actor: $actor,
            product: $usdProduct,
            currency: $usd,
        );
        $usdData = app(DocumentPdfService::class)->invoiceData($this->reloadInvoice($usdInvoice));
        $this->assertStringContainsString('17.5', $usdData['exchange_note'] ?? '');
    }

    public function test_legal_cfdi_note_is_always_present(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'company_id' => Company::factory()->create()->id]);
        $contact = Contact::factory()->create(['language' => Language::Spanish, 'user_id' => $actor->id]);
        [$invoice] = $this->createInvoiceViaApi(contact: $contact, actor: $actor);
        $data = app(DocumentPdfService::class)->invoiceData($this->reloadInvoice($invoice));
        $this->assertSame('Este documento no es un comprobante fiscal (CFDI).', $data['legal_note']);
    }

    public function test_document_language_follows_contact_or_user_locale(): void
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);

        $englishActor = User::factory()->create(['role' => 'admin', 'company_id' => Company::factory()->create()->id]);
        $englishContact = Contact::factory()->create(['language' => Language::English, 'user_id' => $englishActor->id]);
        [$englishInvoice] = $this->createInvoiceViaApi(contact: $englishContact, actor: $englishActor, product: $product);
        $this->assertSame('Invoice', app(DocumentPdfService::class)->invoiceData($this->reloadInvoice($englishInvoice))['title']);

        $spanishContact = Contact::factory()->create(['language' => Language::Spanish, 'user_id' => $englishActor->id]);
        [$spanishInvoice] = $this->createInvoiceViaApi(contact: $spanishContact, actor: $englishActor, product: $product);
        $spanishData = app(DocumentPdfService::class)->invoiceData($this->reloadInvoice($spanishInvoice));
        $this->assertSame('Factura', $spanishData['title']);
        $this->assertSame('Facturado a', $spanishData['recipient_heading']);

        $englishUser = User::factory()->create(['role' => 'user', 'language' => Language::English]);
        $this->grantPermission($englishUser, 'GET_INVOICES', 'POST_INVOICE');
        $neutralContact = Contact::factory()->create(['user_id' => $englishUser->id]);
        [$neutralInvoice] = $this->createInvoiceViaApi(contact: $neutralContact, actor: $englishUser, product: $product);
        $neutralInvoice->load('contact');
        $neutralInvoice->contact->language = null;
        app()->setLocale($englishUser->language->locale());
        $this->assertSame('Invoice', app(DocumentPdfService::class)->invoiceData($neutralInvoice)['title']);
    }

    public function test_invisible_invoice_returns_not_found_and_missing_permission_returns_forbidden(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $this->grantPermission($owner, 'GET_INVOICES', 'POST_INVOICE');
        $other = User::factory()->create(['role' => 'user']);
        $this->grantPermission($other, 'GET_INVOICES');

        $contact = Contact::factory()->create(['user_id' => $owner->id]);
        [$invoice] = $this->createInvoiceViaApi(contact: $contact, actor: $owner);

        $this->actingAsApi($other)->getJson('/api/invoice/'.$invoice->id.'/pdf')->assertNotFound();

        $forbidden = User::factory()->create(['role' => 'user']);
        $this->actingAsApi($forbidden)->getJson('/api/invoice/'.$invoice->id.'/pdf')->assertForbidden();
    }

    public function test_missing_seller_company_returns_unprocessable_entity(): void
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $seller = User::factory()->create(['role' => 'user', 'company_id' => null]);
        $this->grantPermission($seller, 'GET_INVOICES', 'POST_INVOICE');
        $contact = Contact::factory()->create(['user_id' => $seller->id]);
        [$invoice] = $this->createInvoiceViaApi(contact: $contact, actor: $seller, product: $product, withCompany: false);

        $this->actingAsApi($seller)
            ->getJson('/api/invoice/'.$invoice->id.'/pdf')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'El responsable de la venta no tiene empresa asignada.');

        Sale::query()->whereKey($invoice->sale_id)->update(['user_id' => null]);
        $invoice->refresh();

        $this->actingAsApi(User::factory()->create(['role' => 'admin']))
            ->getJson('/api/invoice/'.$invoice->id.'/pdf')
            ->assertUnprocessable();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{0: Invoice, 1: User}
     */
    private function createInvoiceViaApi(
        ?Contact $contact = null,
        ?User $actor = null,
        ?Product $product = null,
        ?Currency $currency = null,
        string $status = 'INV_ISSUED',
        array $extra = [],
        bool $withCompany = true,
    ): array {
        $actor ??= User::factory()->create(['role' => 'admin']);
        if ($actor->role !== 'admin') {
            $this->grantPermission($actor, 'GET_INVOICES', 'POST_INVOICE');
        }

        if ($withCompany && $actor->company_id === null) {
            $actor->update(['company_id' => Company::factory()->create()->id]);
            $actor->refresh();
        }

        $contact ??= Contact::factory()->create(['user_id' => $actor->id]);
        $currency ??= Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product ??= $this->createProduct($currency);

        $response = $this->actingAsApi($actor)->postJson('/api/invoice', array_merge([
            'contact_id' => $contact->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => Status::query()->where('code', $status)->value('id'),
            'currency_id' => $currency->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $extra))->assertCreated();

        $invoice = Invoice::query()->findOrFail($response->json('data.id'));

        return [$invoice, $actor];
    }

    /**
     * @return array{0: Quote, 1: User}
     */
    private function createQuoteForContact(User $actor, Contact $contact, Product $product): array
    {
        $response = $this->actingAsApi($actor)->postJson('/api/quote', [
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
            'currency_id' => $product->currency_id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated();

        return [Quote::query()->findOrFail($response->json('data.id')), $actor];
    }

    private function reloadInvoice(Invoice $invoice): Invoice
    {
        return Invoice::query()->with(self::LOAD)->withPaidAmount()->findOrFail($invoice->id);
    }

    private function pdfResponse(Invoice $invoice): TestResponse
    {
        $actor = User::query()->find($invoice->created_by) ?? User::factory()->create(['role' => 'admin']);

        return $this->actingAsApi($actor)->get('/api/invoice/'.$invoice->id.'/pdf');
    }

    private function pdfText(string $binary): string
    {
        return (new Parser)->parseContent($binary)->getText();
    }

    private function createProduct(Currency $currency, string $price = '1000'): Product
    {
        $product = Product::query()->create([
            'type' => 'service',
            'name' => 'Consulting',
            'slug' => 'consulting-inv-'.fake()->unique()->numerify('###'),
            'description' => 'Consulting service',
            'currency_id' => $currency->id,
            'price_unit' => $price,
        ]);
        $product->taxes()->attach(Tax::query()->where('slug', 'iva_16')->value('id'));

        return $product;
    }

    private function actingAsApi(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
