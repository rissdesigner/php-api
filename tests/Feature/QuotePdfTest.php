<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Currency;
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

class QuotePdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_it_returns_an_inline_pdf_and_stores_the_file(): void
    {
        [$quote] = $this->createQuoteViaApi();

        $response = $this->pdfResponse($quote);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="'.$quote->slug.'.pdf"');

        $this->assertStringStartsWith('%PDF', $response->getContent() ?? '');
        Storage::disk('local')->assertExists('documents/quotes/'.$quote->slug.'.pdf');
    }

    public function test_regeneration_overwrites_the_stored_pdf_with_current_data(): void
    {
        [$quote, $actor] = $this->createQuoteViaApi(extra: ['notes' => 'First version']);

        $this->pdfResponse($quote);
        $first = Storage::disk('local')->get('documents/quotes/'.$quote->slug.'.pdf');

        $this->actingAsApi($actor)
            ->putJson('/api/quote/'.$quote->id, [
                'expiration_date' => now()->addDays(30)->toDateString(),
                'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
                'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
                'notes' => 'Second version',
                'items' => [[
                    'product_id' => $quote->items()->value('product_id'),
                    'quantity' => 1,
                ]],
            ])
            ->assertOk();

        $quote->refresh();
        $this->pdfResponse($quote);

        $second = Storage::disk('local')->get('documents/quotes/'.$quote->slug.'.pdf');
        $this->assertNotSame($first, $second);
        $this->assertStringContainsString('Second version', $this->pdfText($second));
    }

    public function test_pdf_shows_the_sellers_company_not_the_authenticated_users_company(): void
    {
        $sellerCompany = Company::factory()->create(['name' => 'Acme Seller']);
        $adminCompany = Company::factory()->create(['name' => 'Admin Holdings']);
        $seller = User::factory()->create(['company_id' => $sellerCompany->id, 'role' => 'user']);
        $admin = User::factory()->create(['company_id' => $adminCompany->id, 'role' => 'admin']);
        $this->grantPermission($seller, 'GET_QUOTES');

        $contact = Contact::factory()->create(['user_id' => $seller->id]);
        [$quote] = $this->createQuoteViaApi(contact: $contact, actor: $seller);

        $text = $this->pdfText($this->pdfResponse($quote)->getContent() ?? '');

        $this->assertStringContainsString('Acme Seller', $text);
        $this->assertStringNotContainsString('Admin Holdings', $text);
    }

    public function test_pdf_contains_folio_client_product_names_and_total_with_currency(): void
    {
        $product = Product::query()->create([
            'type' => 'service',
            'name' => 'Premium Widget',
            'slug' => 'premium-widget',
            'description' => 'Premium',
            'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
            'price_unit' => '1000',
        ]);
        $product->taxes()->attach(Tax::query()->where('slug', 'iva_16')->value('id'));

        $actor = User::factory()->create(['role' => 'admin', 'company_id' => Company::factory()->create()->id]);
        $contact = Contact::factory()->create(['name' => 'Jane Client', 'user_id' => $actor->id]);
        [$quote] = $this->createQuoteViaApi(contact: $contact, product: $product, actor: $actor);

        $response = $this->pdfResponse($quote);
        $response->assertOk();
        $text = $this->pdfText($response->getContent() ?? '');

        $this->assertStringContainsString($quote->slug, $text);
        $this->assertStringContainsString('Jane Client', $text);
        $this->assertStringContainsString('Premium Widget', $text);
        $this->assertStringContainsString('$1,160.00 MXN', $text);
    }

    public function test_quote_data_groups_taxes_into_separate_rows_matching_quote_tax(): void
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $iva16 = Tax::query()->where('slug', 'iva_16')->firstOrFail();
        $fixed = Tax::query()->create([
            'slug' => 'eco_fee_pdf',
            'name' => 'Eco fee',
            'name_spanish' => 'Cuota ecológica',
            'type' => 'fixed',
            'rate' => '2.5',
            'country_id' => $iva16->country_id,
        ]);

        $product = Product::query()->create([
            'type' => 'service',
            'name' => 'Dual tax item',
            'slug' => 'dual-tax-pdf',
            'description' => 'Dual',
            'currency_id' => $mxn->id,
            'price_unit' => '10',
        ]);
        $product->taxes()->attach([$iva16->id, $fixed->id]);

        [$quote] = $this->createQuoteViaApi(product: $product, items: [[
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_price' => 10,
            'tax_ids' => [$iva16->id, $fixed->id],
        ]]);

        $quote->refresh();
        $data = app(DocumentPdfService::class)->quoteData($quote);

        $taxLabels = collect($data['totals'])
            ->pluck('label')
            ->reject(fn (string $label): bool => in_array($label, [__('Subtotal'), __('Discount')], true))
            ->values();

        $this->assertCount(2, $taxLabels);

        $taxAmounts = collect(app(DocumentPdfService::class)->quoteData($quote->fresh(['items.taxes.tax']))['totals'])
            ->filter(fn (array $row): bool => ! in_array($row['label'], [__('Subtotal'), __('Discount')], true))
            ->map(fn (array $row): float => (float) str_replace(',', '', explode(' ', $row['amount'])[0]));

        $this->assertEqualsWithDelta((float) $quote->tax, $taxAmounts->sum(), 0.01);
    }

    public function test_discount_column_and_row_appear_only_when_a_line_has_discount(): void
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);

        [$quote] = $this->createQuoteViaApi(product: $product);
        $data = app(DocumentPdfService::class)->quoteData($quote->fresh(['items.product', 'items.taxes.tax']));

        $this->assertFalse($data['show_discount']);
        $this->assertFalse(collect($data['totals'])->contains('label', __('Discount')));

        $actor = User::query()->find($quote->created_by);
        $this->grantPermission($actor, 'QUOTE_APPLY_DISCOUNT', 'PUT_QUOTE_ID');

        $this->actingAsApi($actor)->putJson('/api/quote/'.$quote->id, [
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
            'currency_id' => $mxn->id,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'discount' => 10,
                'discount_type' => 'percentage',
            ]],
        ])->assertOk();

        $quote->refresh();
        $discounted = app(DocumentPdfService::class)->quoteData($quote->fresh(['items.product', 'items.taxes.tax', 'sale.user.company.address.state', 'sale.user.company.address.country', 'contact.companyContact', 'contact.mainPhone', 'contact.mainAddress.state', 'contact.mainAddress.country', 'currency']));

        $this->assertTrue($discounted['show_discount']);
        $this->assertStringContainsString('(10%)', (string) ($discounted['items'][0]['discount'] ?? ''));
        $discountRow = collect($discounted['totals'])->first(
            fn (array $row): bool => str_starts_with($row['amount'], '-')
        );
        $this->assertNotNull($discountRow);
        $this->assertStringContainsString(number_format((float) $quote->discount, 2, '.', ','), $discountRow['amount']);

        $computed = bcadd(bcsub((string) $quote->subtotal, (string) $quote->discount, 2), (string) $quote->tax, 2);
        $this->assertSame((string) $quote->total, $computed);
    }

    public function test_pdf_keeps_the_tax_line_when_the_tax_is_deleted(): void
    {
        [$quote] = $this->createQuoteViaApi();

        Tax::query()->where('slug', 'iva_16')->delete();

        $data = app(DocumentPdfService::class)->quoteData($quote->fresh());
        $labels = collect($data['totals'])->pluck('label');

        $this->assertTrue($labels->contains(fn (string $label): bool => str_contains($label, 'VAT 16%')));
    }

    public function test_document_language_follows_contact_or_user_locale(): void
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);

        $load = [
            'sale.user.company.address.state',
            'sale.user.company.address.country',
            'contact.companyContact',
            'contact.mainPhone',
            'contact.mainAddress.state',
            'contact.mainAddress.country',
            'currency',
            'items.product',
            'items.taxes.tax',
        ];

        $englishActor = User::factory()->create(['role' => 'admin', 'company_id' => Company::factory()->create()->id]);
        $englishContact = Contact::factory()->create(['language' => Language::English, 'user_id' => $englishActor->id]);
        [$englishQuote] = $this->createQuoteViaApi(contact: $englishContact, product: $product, actor: $englishActor);
        $this->assertSame('Quote', app(DocumentPdfService::class)->quoteData($englishQuote->fresh($load))['title']);

        $spanishActor = User::factory()->create(['role' => 'admin', 'company_id' => Company::factory()->create()->id]);
        $spanishContact = Contact::factory()->create(['language' => Language::Spanish, 'user_id' => $spanishActor->id]);
        [$spanishQuote] = $this->createQuoteViaApi(contact: $spanishContact, product: $product, actor: $spanishActor);
        $spanishData = app(DocumentPdfService::class)->quoteData($spanishQuote->fresh($load));
        $this->assertSame('Cotización', $spanishData['title']);
        $this->assertSame('Descripción', $spanishData['columns']['description']);
        $this->assertSame('Notas y términos', $spanishData['notes_heading']);

        $spanishUser = User::factory()->create([
            'role' => 'admin',
            'language' => Language::Spanish,
            'company_id' => Company::factory()->create()->id,
        ]);
        $englishOnlyContact = Contact::factory()->create(['language' => Language::English, 'user_id' => $spanishUser->id]);
        [$mixedQuote] = $this->createQuoteViaApi(contact: $englishOnlyContact, product: $product, actor: $spanishUser);
        $mixedData = app(DocumentPdfService::class)->quoteData($mixedQuote->fresh($load));
        $this->assertSame('Description', $mixedData['columns']['description']);
        $this->assertSame('Notes and terms', $mixedData['notes_heading']);

        $englishUser = User::factory()->create(['role' => 'user', 'language' => Language::English]);
        $this->grantPermission($englishUser, 'GET_QUOTES', 'POST_QUOTE');
        $neutralContact = Contact::factory()->create(['user_id' => $englishUser->id]);
        [$neutralQuote] = $this->createQuoteViaApi(contact: $neutralContact, product: $product, actor: $englishUser);

        app()->setLocale($englishUser->language->locale());
        $neutralQuote->load('contact');
        $neutralQuote->contact->language = null;
        $this->assertSame('Quote', app(DocumentPdfService::class)->quoteData($neutralQuote)['title']);
    }

    public function test_invisible_quote_returns_not_found_and_missing_permission_returns_forbidden(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $this->grantPermission($owner, 'GET_QUOTES', 'POST_QUOTE');
        $other = User::factory()->create(['role' => 'user']);
        $this->grantPermission($other, 'GET_QUOTES');

        $contact = Contact::factory()->create(['user_id' => $owner->id]);
        [$quote] = $this->createQuoteViaApi(contact: $contact, actor: $owner);

        $this->actingAsApi($other)->getJson('/api/quote/'.$quote->id.'/pdf')->assertNotFound();

        $forbidden = User::factory()->create(['role' => 'user']);
        $this->actingAsApi($forbidden)->getJson('/api/quote/'.$quote->id.'/pdf')->assertForbidden();
    }

    public function test_missing_seller_company_returns_unprocessable_entity(): void
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);
        $seller = User::factory()->create(['role' => 'user', 'company_id' => null]);
        $this->grantPermission($seller, 'GET_QUOTES', 'POST_QUOTE');
        $contact = Contact::factory()->create(['user_id' => $seller->id]);
        [$quote] = $this->createQuoteViaApi(contact: $contact, product: $product, actor: $seller, withCompany: false);

        $this->actingAsApi($seller)
            ->getJson('/api/quote/'.$quote->id.'/pdf')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'El responsable de la venta no tiene empresa asignada.');

        Sale::query()->whereKey($quote->sale_id)->update(['user_id' => null]);
        $quote->refresh();

        $this->actingAsApi(User::factory()->create(['role' => 'admin']))
            ->getJson('/api/quote/'.$quote->id.'/pdf')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'El responsable de la venta no tiene empresa asignada.');
    }

    public function test_webp_company_logo_is_embedded_as_png_data_uri(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD webp support is not available.');
        }

        $company = Company::factory()->create();
        $seller = User::factory()->create(['company_id' => $company->id, 'role' => 'user']);
        $this->grantPermission($seller, 'GET_QUOTES', 'POST_QUOTE');
        $path = 'companies/'.$company->id.'/logo.webp';
        $image = imagecreatetruecolor(10, 10);
        imagefilledrectangle($image, 0, 0, 9, 9, imagecolorallocate($image, 79, 98, 40));
        ob_start();
        imagewebp($image);
        $binary = ob_get_clean() ?: '';
        imagedestroy($image);
        Storage::disk('public')->put($path, $binary);
        $company->update(['image' => $path]);

        $contact = Contact::factory()->create(['user_id' => $seller->id]);
        [$quote] = $this->createQuoteViaApi(contact: $contact, actor: $seller);

        $data = app(DocumentPdfService::class)->quoteData($quote->fresh([
            'sale.user.company',
            'items.product',
            'items.taxes.tax',
            'contact',
            'currency',
        ]));

        $this->assertNotNull($data['issuer']['logo']);
        $this->assertStringStartsWith('data:image/png;base64,', $data['issuer']['logo']);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{0: Quote, 1: User}
     */
    private function createQuoteViaApi(
        ?Contact $contact = null,
        ?User $actor = null,
        ?Product $product = null,
        array $extra = [],
        ?array $items = null,
        bool $withCompany = true,
    ): array {
        $actor ??= User::factory()->create(['role' => 'admin']);
        if ($actor->role !== 'admin') {
            $this->grantPermission($actor, 'GET_QUOTES', 'POST_QUOTE');
        }

        if ($withCompany && $actor->company_id === null) {
            $actor->update(['company_id' => Company::factory()->create()->id]);
            $actor->refresh();
        }

        $contact ??= Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product ??= $this->createProduct($mxn);

        $payload = array_merge([
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
            'currency_id' => $mxn->id,
            'items' => $items ?? [['product_id' => $product->id, 'quantity' => 1]],
        ], $extra);

        $response = $this->actingAsApi($actor)->postJson('/api/quote', $payload)->assertCreated();
        $quote = Quote::query()->findOrFail($response->json('data.id'));

        return [$quote, $actor];
    }

    private function pdfResponse(Quote $quote): TestResponse
    {
        $actor = User::query()->find($quote->created_by) ?? User::factory()->create(['role' => 'admin']);

        return $this->actingAsApi($actor)->get('/api/quote/'.$quote->id.'/pdf');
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
            'slug' => 'consulting-pdf-'.fake()->unique()->numerify('###'),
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
