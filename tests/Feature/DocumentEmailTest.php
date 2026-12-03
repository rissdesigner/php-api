<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\Currency;
use App\Models\Email;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\SaleLog;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use App\Services\Llm\LlmClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Fakes\FakeLlmClient;
use Tests\TestCase;

class DocumentEmailTest extends TestCase
{
    use RefreshDatabase;

    private FakeLlmClient $llm;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Mail::fake();
        $this->llm = new FakeLlmClient;
        $this->app->instance(LlmClient::class, $this->llm);
    }

    public function test_the_user_saves_a_sanitized_signature(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($user)
            ->postJson("/api/user/{$user->id}/config", [
                'email_signature' => '<p><strong>Ada</strong></p><script>alert(1)</script>',
            ])
            ->assertOk()
            ->assertJsonPath('data.email_signature', '<p><strong>Ada</strong></p>');

        $this->assertSame('<p><strong>Ada</strong></p>', $user->fresh()->email_signature);
    }

    public function test_a_quote_draft_uses_the_model_and_appends_the_signature(): void
    {
        $actor = $this->seller();
        $actor->update(['email_signature' => '<p><strong>Ada</strong></p>']);
        $contact = Contact::factory()->create([
            'user_id' => $actor->id,
            'name' => 'Jane Client',
            'email' => 'jane@example.com',
        ]);
        $quote = $this->createQuote($actor, $contact);
        $this->llm->data = [
            'subject' => 'Your quote',
            'body' => '<p>Hello Jane</p><script>alert(1)</script>',
        ];

        $this->actingAsApi($actor)
            ->postJson("/api/quote/{$quote->id}/email/draft")
            ->assertOk()
            ->assertJsonPath('data.subject', 'Your quote')
            ->assertJsonPath('data.to.0', 'jane@example.com')
            ->assertJsonPath('data.body', '<p>Hello Jane</p><p><br></p><p><strong>Ada</strong></p>');

        $prompt = $this->llm->lastRequest()?->prompt;
        $this->assertStringContainsString('Jane Client', (string) $prompt);
        $this->assertStringContainsString($quote->slug, (string) $prompt);
        $this->assertNotNull($this->llm->lastRequest()?->schema);
    }

    public function test_sending_a_quote_attaches_the_pdf_and_writes_the_sale_log(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'email' => 'jane@example.com']);
        $quote = $this->createQuote($actor, $contact);

        $response = $this->actingAsApi($actor)->postJson('/api/email', [
            'subject' => 'Your quote',
            'body' => '<p>Hello</p><p><strong>Ada</strong></p>',
            'to' => ['jane@example.com'],
            'documentable_type' => 'quote',
            'documentable_id' => $quote->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.documentable_type', 'quote')
            ->assertJsonPath('data.documentable_id', $quote->id)
            ->assertJsonPath('data.attachments.0.original_name', $quote->slug.'.pdf')
            ->assertJsonMissingPath('data.attachments.0.path')
            ->assertJsonMissingPath('data.error');

        $email = Email::query()->with('attachments')->findOrFail($response->json('data.id'));
        Storage::disk('local')->assertExists($email->attachments[0]->path);
        $log = SaleLog::query()->where('sale_id', $quote->sale_id)->where('email_id', $email->id)->first();
        $this->assertNotNull($log);
        $this->assertSame('Correo: Your quote', $log->name);
        $this->assertSame('Para: jane@example.com', $log->description);
        $this->assertSame('public', $log->type->value);
        $this->assertSame('medium', $log->priority->value);
    }

    public function test_sending_an_invoice_attaches_its_pdf(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'email' => 'jane@example.com']);
        $invoice = $this->createInvoice($actor, $contact);

        $response = $this->actingAsApi($actor)->postJson('/api/email', [
            'subject' => 'Your invoice',
            'body' => '<p>Hello</p>',
            'to' => ['jane@example.com'],
            'bcc' => ['boss@example.com'],
            'documentable_type' => 'invoice',
            'documentable_id' => $invoice->id,
        ])->assertCreated()
            ->assertJsonPath('data.documentable_type', 'invoice')
            ->assertJsonPath('data.documentable_id', $invoice->id)
            ->assertJsonPath('data.bcc', 'boss@example.com')
            ->assertJsonPath('data.attachments.0.original_name', $invoice->slug.'.pdf')
            ->assertJsonMissingPath('data.attachments.0.path');

        $this->assertTrue(SaleLog::query()
            ->where('sale_id', $invoice->sale_id)
            ->where('email_id', $response->json('data.id'))
            ->where('description', "Para: jane@example.com\nBCC: boss@example.com")
            ->exists());
    }

    public function test_the_document_pdf_does_not_count_against_the_attachment_limit(): void
    {
        config(['email.max_attachments' => 2]);
        $actor = $this->seller();
        $quote = $this->createQuote($actor, Contact::factory()->create(['user_id' => $actor->id]));

        $this->actingAsApi($actor)->post('/api/email', [
            'subject' => 'Your quote',
            'body' => '<p>Hello</p>',
            'to' => ['jane@example.com'],
            'documentable_type' => 'quote',
            'documentable_id' => $quote->id,
            'attachments' => [
                UploadedFile::fake()->create('terms.pdf', 12, 'application/pdf'),
                UploadedFile::fake()->create('catalog.pdf', 12, 'application/pdf'),
            ],
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonCount(3, 'data.attachments')
            ->assertJsonPath('data.attachments.0.original_name', $quote->slug.'.pdf');
    }

    public function test_the_document_pdf_counts_against_the_total_size(): void
    {
        // The upload fills the limit exactly, so the PDF is what goes over it.
        config(['email.max_total_kilobytes' => 1024]);
        $actor = $this->seller();
        $quote = $this->createQuote($actor, Contact::factory()->create(['user_id' => $actor->id]));

        $this->actingAsApi($actor)->post('/api/email', [
            'subject' => 'Your quote',
            'body' => '<p>Hello</p>',
            'to' => ['jane@example.com'],
            'documentable_type' => 'quote',
            'documentable_id' => $quote->id,
            'attachments' => [UploadedFile::fake()->create('terms.pdf', 1024, 'application/pdf')],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachments' => 'incluido el PDF del documento']);

        $this->assertSame(0, Email::query()->count());
        $this->assertSame('QT_DRAFT', $quote->fresh()->status->code);
    }

    public function test_a_quote_can_be_sent_without_the_pdf(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'email' => 'jane@example.com']);
        $quote = $this->createQuote($actor, $contact);

        $this->actingAsApi($actor)->postJson('/api/email', [
            'subject' => 'Your quote',
            'body' => '<p>Hello</p>',
            'to' => ['jane@example.com'],
            'documentable_type' => 'quote',
            'documentable_id' => $quote->id,
            'attach_document_pdf' => false,
        ])->assertCreated()
            ->assertJsonCount(0, 'data.attachments');

        $this->assertSame('QT_DRAFT', $quote->fresh()->status->code);
    }

    public function test_sending_a_draft_quote_with_its_pdf_marks_it_sent_and_logs_the_change(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'email' => 'jane@example.com']);
        $quote = $this->createQuote($actor, $contact);

        $this->sendDocument($actor, 'quote', $quote->id)->assertJsonPath('data.status', 'sent');

        $this->assertSame('QT_SENT', $quote->fresh()->status->code);
        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $quote->sale_id,
            'name' => 'Borrador => Enviada',
            'created_by' => $actor->id,
        ]);
    }

    public function test_sending_a_draft_invoice_with_its_pdf_marks_it_issued_and_logs_the_change(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'email' => 'jane@example.com']);
        $invoice = $this->createInvoice($actor, $contact);

        $this->sendDocument($actor, 'invoice', $invoice->id);

        $this->assertSame('INV_ISSUED', $invoice->fresh()->status->code);
        $this->assertDatabaseHas('sale_logs', [
            'sale_id' => $invoice->sale_id,
            'name' => 'Borrador => Emitida',
            'created_by' => $actor->id,
        ]);
    }

    public function test_a_quote_past_sent_keeps_its_status(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'email' => 'jane@example.com']);
        $quote = $this->createQuote($actor, $contact);
        $quote->update(['status_id' => Status::query()->where('code', 'QT_REJECTED')->value('id')]);

        $this->sendDocument($actor, 'quote', $quote->id);

        $this->assertSame('QT_REJECTED', $quote->fresh()->status->code);
        $this->assertFalse(SaleLog::query()->where('sale_id', $quote->sale_id)->where('name', 'like', '% => %')->exists());
    }

    public function test_a_failed_delivery_leaves_the_quote_in_draft(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'email' => 'jane@example.com']);
        $quote = $this->createQuote($actor, $contact);
        Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('535 Authentication failed'));

        $this->sendDocument($actor, 'quote', $quote->id)->assertJsonPath('data.status', 'failed');

        $this->assertSame('QT_DRAFT', $quote->fresh()->status->code);
    }

    public function test_an_invoice_locked_by_a_payment_is_emailed_and_keeps_its_status(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'email' => 'jane@example.com']);
        $invoice = $this->createInvoice($actor, $contact);
        Payment::query()->create([
            'slug' => 'PY-T-000020',
            'contact_id' => $contact->id,
            'sale_id' => $invoice->sale_id,
            'invoice_id' => $invoice->id,
            'status_id' => Status::query()->where('code', 'PAY_APPLIED')->value('id'),
            'payment_date' => now()->toDateString(),
            'amount' => 100,
            'currency_id' => $invoice->currency_id,
            'exchange_rate' => 1,
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'created_by' => $actor->id,
        ]);

        $this->sendDocument($actor, 'invoice', $invoice->id)->assertJsonPath('data.status', 'sent');

        $this->assertSame('INV_DRAFT', $invoice->fresh()->status->code);
    }

    public function test_removed_document_send_routes_are_not_found(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create(['user_id' => $actor->id, 'email' => 'jane@example.com']);
        $quote = $this->createQuote($actor, $contact);
        $invoice = $this->createInvoice($actor, $contact);
        $payload = [
            'subject' => 'Hello',
            'body' => '<p>Hello</p>',
            'to' => ['jane@example.com'],
        ];

        $this->actingAsApi($actor)->postJson("/api/quote/{$quote->id}/email", $payload)->assertNotFound();
        $this->actingAsApi($actor)->postJson("/api/invoice/{$invoice->id}/email", $payload)->assertNotFound();
    }

    public function test_each_document_type_links_the_email_and_writes_its_log(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create([
            'user_id' => $actor->id,
            'email' => 'jane@example.com',
        ]);
        $sale = Sale::query()->create([
            'slug' => 'SL-T-000010',
            'contact_id' => $contact->id,
            'user_id' => $actor->id,
            'created_by' => $actor->id,
        ]);
        $event = Event::query()->create([
            'slug' => 'EV-T-000010',
            'contact_id' => $contact->id,
            'name' => 'Kickoff',
            'event_type_id' => EventType::query()->where('code', 'meeting')->value('id'),
            'status_id' => Status::query()->where('code', 'EV_PENDING')->value('id'),
            'start_at' => now(),
            'user_id' => $actor->id,
            'created_by' => $actor->id,
        ]);
        $opportunity = Opportunity::query()->create([
            'slug' => 'OP-T-000010',
            'sale_id' => $sale->id,
            'contact_id' => $contact->id,
            'name' => 'Deal',
            'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
            'amount' => 1000,
            'user_id' => $actor->id,
            'status_id' => Status::query()->where('code', 'OPP_PROSPECTING')->value('id'),
            'created_by' => $actor->id,
        ]);
        $payment = Payment::query()->create([
            'slug' => 'PY-T-000010',
            'contact_id' => $contact->id,
            'sale_id' => $sale->id,
            'status_id' => Status::query()->where('code', 'PAY_APPLIED')->value('id'),
            'payment_date' => now()->toDateString(),
            'amount' => 100,
            'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
            'exchange_rate' => 1,
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'created_by' => $actor->id,
        ]);

        $documents = [
            'contact' => [$contact->id, 'contact_logs', 'contact_id', $contact->id],
            'event' => [$event->id, 'contact_logs', 'contact_id', $contact->id],
            'opportunity' => [$opportunity->id, 'sale_logs', 'sale_id', $sale->id],
            'payment' => [$payment->id, 'sale_logs', 'sale_id', $sale->id],
        ];

        foreach ($documents as $type => [$id, $table, $column, $ownerId]) {
            $emailId = $this->actingAsApi($actor)->postJson('/api/email', [
                'subject' => 'Hello '.$type,
                'body' => '<p>Hello</p>',
                'to' => ['jane@example.com'],
                'documentable_type' => $type,
                'documentable_id' => $id,
            ])->assertCreated()
                ->assertJsonPath('data.documentable_type', $type)
                ->assertJsonPath('data.documentable_id', $id)
                ->json('data.id');

            $this->assertDatabaseHas($table, [
                $column => $ownerId,
                'email_id' => $emailId,
                'name' => 'Correo: Hello '.$type,
            ]);
        }

        $this->assertSame(2, ContactLog::query()->whereNotNull('email_id')->count());
        $this->assertSame(2, SaleLog::query()->whereNotNull('email_id')->count());
    }

    public function test_document_email_routes_honor_permission_and_visibility(): void
    {
        $actor = $this->seller();
        $quote = $this->createQuote($actor, Contact::factory()->create(['user_id' => $actor->id]));
        $other = User::factory()->create(['role' => 'user']);

        $this->actingAsApi($other)
            ->postJson("/api/quote/{$quote->id}/email/draft")
            ->assertForbidden();

        $this->grantPermission($other, 'POST_QUOTE_ID_EMAIL');

        $this->actingAsApi($other)
            ->postJson("/api/quote/{$quote->id}/email/draft")
            ->assertNotFound();
    }

    public function test_ai_drafts_share_the_per_user_ai_rate_limit(): void
    {
        $actor = $this->seller();
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $quote = $this->createQuote($actor, $contact);
        $invoice = $this->createInvoice($actor, $contact);
        $this->llm->data = ['subject' => 'Your document', 'body' => '<p>Hello</p>'];

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->actingAsApi($actor)->postJson("/api/quote/{$quote->id}/email/draft")->assertOk();
        }

        $this->actingAsApi($actor)->postJson("/api/quote/{$quote->id}/email/draft")->assertTooManyRequests();
        $this->actingAsApi($actor)->postJson("/api/invoice/{$invoice->id}/email/draft")->assertTooManyRequests();
        $this->assertCount(10, $this->llm->requests);
    }

    private function sendDocument(User $actor, string $type, int $id): TestResponse
    {
        return $this->actingAsApi($actor)->postJson('/api/email', [
            'subject' => 'Your document',
            'body' => '<p>Hello</p>',
            'to' => ['jane@example.com'],
            'documentable_type' => $type,
            'documentable_id' => $id,
        ])->assertCreated();
    }

    private function seller(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'company_id' => Company::factory()->create()->id,
        ]);
    }

    private function createQuote(User $actor, Contact $contact): Quote
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        $response = $this->actingAsApi($actor)->postJson('/api/quote', [
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $this->product($mxn)->id, 'quantity' => 1]],
        ])->assertCreated();

        return Quote::query()->findOrFail($response->json('data.id'));
    }

    private function createInvoice(User $actor, Contact $contact): Invoice
    {
        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();

        $response = $this->actingAsApi($actor)->postJson('/api/invoice', [
            'contact_id' => $contact->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status_id' => Status::query()->where('code', 'INV_DRAFT')->value('id'),
            'currency_id' => $mxn->id,
            'items' => [['product_id' => $this->product($mxn)->id, 'quantity' => 1]],
        ])->assertCreated();

        return Invoice::query()->findOrFail($response->json('data.id'));
    }

    private function product(Currency $currency): Product
    {
        $product = Product::query()->create([
            'type' => 'service',
            'name' => 'Consulting',
            'slug' => 'consulting-'.fake()->unique()->numerify('###'),
            'description' => 'Consulting service',
            'currency_id' => $currency->id,
            'price_unit' => 1000,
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
