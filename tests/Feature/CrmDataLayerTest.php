<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\LostReason;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Sequence;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\OpportunityService;
use App\Services\QuoteService;
use App\Services\SequenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CrmDataLayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_folio_is_sequential_and_reuses_existing_sequence_row(): void
    {
        $service = app(SequenceService::class);
        $year = (int) now()->format('Y');

        $first = $service->generateFolio('sale');
        $second = $service->generateFolio('sale');

        $this->assertSame('SE-'.$year.'-000001', $first);
        $this->assertSame('SE-'.$year.'-000002', $second);
        $this->assertSame(2, Sequence::query()->where('type', 'sale')->where('year', $year)->value('last_number'));
    }

    public function test_generate_folio_formats_quote_and_invoice_prefixes(): void
    {
        $service = app(SequenceService::class);
        $year = (int) now()->format('Y');

        $this->assertSame('OP-'.$year.'-000001', $service->generateFolio('opportunity'));
        $this->assertSame('QT-'.$year.'-000001', $service->generateFolio('quote'));
        $this->assertSame('INV-'.$year.'-000001', $service->generateFolio('invoice'));
    }

    public function test_creating_opportunity_quote_or_invoice_without_sale_opens_a_sale(): void
    {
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

        $year = (int) now()->format('Y');
        $this->assertSame('OP-'.$year.'-000001', $opportunity->slug);
        $this->assertDatabaseHas('sales', ['id' => $opportunity->sale_id, 'contact_id' => $contact->id]);

        $quote = app(QuoteService::class)->create([
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ], $actor);

        $this->assertNotSame($opportunity->sale_id, $quote->sale_id);

        $invoice = app(InvoiceService::class)->create([
            'contact_id' => $contact->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => Status::query()->where('code', 'INV_DRAFT')->value('id'),
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $actor);

        $this->assertNotSame($quote->sale_id, $invoice->sale_id);
        $this->assertSame(3, Sale::query()->where('contact_id', $contact->id)->count());
    }

    public function test_lost_reason_is_required_only_for_lost_opportunity_status(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $lostReason = LostReason::query()->where('code', 'price')->firstOrFail();

        $opportunity = app(OpportunityService::class)->create([
            'contact_id' => $contact->id,
            'name' => 'Deal to lose',
            'currency_id' => $mxn->id,
            'amount' => 5000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
        ], $actor);

        $this->expectException(ValidationException::class);
        app(OpportunityService::class)->updateStatus($opportunity, [
            'status_id' => Status::query()->where('code', 'OPP_LOST')->value('id'),
        ], $actor);
    }

    public function test_lost_reason_is_rejected_for_non_lost_status(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $lostReason = LostReason::query()->where('code', 'price')->firstOrFail();

        $opportunity = app(OpportunityService::class)->create([
            'contact_id' => $contact->id,
            'name' => 'Active deal',
            'currency_id' => $mxn->id,
            'amount' => 5000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
        ], $actor);

        $this->expectException(ValidationException::class);
        app(OpportunityService::class)->updateStatus($opportunity, [
            'status_id' => Status::query()->where('code', 'OPP_WON')->value('id'),
            'lost_reason_id' => $lostReason->id,
        ], $actor);
    }

    public function test_closed_at_is_set_for_won_and_lost_opportunities(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $lostReason = LostReason::query()->where('code', 'price')->firstOrFail();

        $won = app(OpportunityService::class)->create([
            'contact_id' => $contact->id,
            'name' => 'Won deal',
            'currency_id' => $mxn->id,
            'amount' => 5000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_WON')->value('id'),
        ], $actor);

        $lost = app(OpportunityService::class)->create([
            'contact_id' => $contact->id,
            'name' => 'Lost deal',
            'currency_id' => $mxn->id,
            'amount' => 4000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_LOST')->value('id'),
            'lost_reason_id' => $lostReason->id,
        ], $actor);

        $active = app(OpportunityService::class)->create([
            'contact_id' => $contact->id,
            'name' => 'Open deal',
            'currency_id' => $mxn->id,
            'amount' => 3000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
        ], $actor);

        $this->assertNotNull($won->closed_at);
        $this->assertNotNull($lost->closed_at);
        $this->assertNull($active->closed_at);
    }

    public function test_exchange_rate_is_frozen_when_document_is_created(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);

        $quote = app(QuoteService::class)->create([
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(10)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $actor);

        Currency::query()->where('slug', 'MXN')->update(['rate' => '2.000000']);

        $quote->refresh();
        $this->assertSame('1.000000', (string) $quote->exchange_rate);
    }

    public function test_quote_chain_uses_parent_quote_id_without_version_column(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $product = $this->createProduct($mxn);

        $first = app(QuoteService::class)->create([
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(10)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $actor);

        $second = app(QuoteService::class)->create([
            'contact_id' => $contact->id,
            'sale_id' => $first->sale_id,
            'parent_quote_id' => $first->id,
            'expiration_date' => now()->addDays(20)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_SENT')->value('id'),
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ], $actor);

        $this->assertSame($first->id, $second->parent_quote_id);
        $this->assertFalse(Schema::hasColumn('quotes', 'version'));
    }

    public function test_status_colors_can_repeat_across_types_but_not_within_type(): void
    {
        $sharedColor = '#3B82F6';

        $this->assertTrue(
            Status::query()->where('type', 'contact')->where('color', $sharedColor)->exists()
        );
        $this->assertTrue(
            Status::query()->where('type', 'opportunity')->where('color', $sharedColor)->exists()
        );
        $this->assertSame(
            1,
            Status::query()->where('type', 'opportunity')->where('color', $sharedColor)->count()
        );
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
}
