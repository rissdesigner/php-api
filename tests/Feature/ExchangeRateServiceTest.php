<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Status;
use App\Models\User;
use App\Services\ExchangeRateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ExchangeRateServiceTest extends TestCase
{
    use RefreshDatabase;

    private const BANXICO_URL = 'https://www.banxico.org.mx/SieAPIRest/service/v1/series/SF43718/datos/oportuno';

    private User $actor;

    private Contact $contact;

    private Currency $usd;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.banxico.token' => 'test-token']);
        Http::preventStrayRequests();

        $this->actor = User::factory()->create(['role' => 'admin']);
        $this->contact = Contact::factory()->create(['user_id' => $this->actor->id]);
        $this->usd = Currency::query()->where('slug', 'USD')->firstOrFail();
        $this->product = Product::query()->create([
            'type' => 'service',
            'name' => 'Consulting',
            'slug' => 'consulting-'.fake()->unique()->numerify('###'),
            'currency_id' => $this->usd->id,
            'price_unit' => 100,
        ]);
    }

    public function test_the_first_usd_document_of_the_day_fetches_and_stores_the_rate(): void
    {
        $this->fakeBanxico('18.3650');

        $this->storeInvoice($this->usd)->assertCreated()->assertJsonPath('data.exchange_rate', '18.365000');

        Http::assertSent(fn ($request) => $request->url() === self::BANXICO_URL
            && $request->hasHeader('Bmx-Token', 'test-token'));
        $this->assertDatabaseHas('exchange_rates', ['exchange_rate' => '18.365000']);
        $this->assertSame('18.365000', $this->usd->fresh()->rate);
    }

    public function test_the_rate_is_fetched_only_once_per_day(): void
    {
        $this->fakeBanxico('18.3650');

        $this->storeInvoice($this->usd)->assertCreated();
        $this->storeQuote()->assertCreated()->assertJsonPath('data.exchange_rate', '18.365000');
        $this->storePayment()->assertCreated()->assertJsonPath('data.exchange_rate', '18.365000');

        Http::assertSentCount(1);
        $this->assertSame(1, ExchangeRate::query()->count());
    }

    public function test_non_usd_documents_do_not_query_banxico(): void
    {
        $this->fakeBanxico('18.3650');
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        $this->storeInvoice($mxn)->assertCreated()->assertJsonPath('data.exchange_rate', '1.000000');

        Http::assertNothingSent();
    }

    public function test_unusable_response_falls_back_to_the_latest_history_rate(): void
    {
        ExchangeRate::query()->create(['date' => now()->subDays(3)->toDateString(), 'exchange_rate' => '17.9000']);
        $this->fakeBanxico('N/E');

        $this->assertSame('17.900000', app(ExchangeRateService::class)->rateFor($this->usd));
        $this->assertSame(1, ExchangeRate::query()->count());
    }

    public function test_failed_request_without_history_falls_back_to_the_currency_rate(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->assertSame('17.500000', app(ExchangeRateService::class)->rateFor($this->usd));
        $this->assertSame(0, ExchangeRate::query()->count());
    }

    public function test_server_error_is_retried_on_the_next_document(): void
    {
        Http::fakeSequence()->push([], 500)->push($this->banxicoBody('18.1000'));

        $service = app(ExchangeRateService::class);

        $this->assertSame('17.500000', $service->rateFor($this->usd));
        $this->assertSame('18.100000', $service->rateFor($this->usd->fresh()));
        Http::assertSentCount(2);
    }

    public function test_missing_token_skips_the_request(): void
    {
        config(['services.banxico.token' => null]);

        $this->assertSame('17.500000', app(ExchangeRateService::class)->rateFor($this->usd));

        Http::assertNothingSent();
    }

    private function fakeBanxico(string $value): void
    {
        Http::fake([self::BANXICO_URL => Http::response($this->banxicoBody($value))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function banxicoBody(string $value): array
    {
        return ['bmx' => ['series' => [[
            'idSerie' => 'SF43718',
            'datos' => [['fecha' => now()->format('d/m/Y'), 'dato' => $value]],
        ]]]];
    }

    private function storeInvoice(Currency $currency): TestResponse
    {
        return $this->api()->postJson('/api/invoice', [
            'contact_id' => $this->contact->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => Status::query()->where('code', 'INV_ISSUED')->value('id'),
            'currency_id' => $currency->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ]);
    }

    private function storeQuote(): TestResponse
    {
        return $this->api()->postJson('/api/quote', [
            'contact_id' => $this->contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
            'currency_id' => $this->usd->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ]);
    }

    private function storePayment(): TestResponse
    {
        return $this->api()->postJson('/api/payment', [
            'contact_id' => $this->contact->id,
            'status_id' => Status::query()->where('code', 'PAY_APPLIED')->value('id'),
            'payment_date' => now()->toDateString(),
            'amount' => 50,
            'currency_id' => $this->usd->id,
            'payment_method_id' => PaymentMethod::query()->where('slug', 'transfer')->value('id'),
        ]);
    }

    private function api(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->actor->createToken('api')->plainTextToken);
    }
}
