<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Enums\LogVisibility;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\Currency;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Product;
use App\Models\Status;
use App\Models\User;
use App\Services\Llm\LlmClient;
use App\Services\Llm\LlmException;
use App\Services\Llm\LlmRequest;
use App\Services\Llm\LlmResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactInsightTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Contact $contact;

    private FakeLlmClient $llm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->contact = Contact::factory()->create(['user_id' => $this->actor->id, 'name' => 'Acme Corp']);
        $this->llm = new FakeLlmClient;
        $this->app->instance(LlmClient::class, $this->llm);
    }

    public function test_routes_require_authentication(): void
    {
        $this->getJson("/api/contact/{$this->contact->id}/ai/summary")->assertUnauthorized();
        $this->postJson("/api/contact/{$this->contact->id}/ai/summary")->assertUnauthorized();
    }

    public function test_permissions_are_enforced_per_action(): void
    {
        $viewer = User::factory()->create(['role' => 'user']);
        $this->contact->update(['user_id' => $viewer->id]);

        $this->api($viewer)->getJson("/api/contact/{$this->contact->id}/ai/summary")->assertForbidden();

        $this->grantPermission($viewer, 'GET_CONTACT_ID_AI');

        $this->api($viewer)->getJson("/api/contact/{$this->contact->id}/ai/summary")->assertOk();
        $this->api($viewer)->postJson("/api/contact/{$this->contact->id}/ai/summary")->assertForbidden();
    }

    public function test_unknown_insight_type_is_not_found(): void
    {
        $this->api()->postJson("/api/contact/{$this->contact->id}/ai/poem")->assertNotFound();
    }

    public function test_summary_is_generated_and_stored(): void
    {
        ContactLog::factory()->create([
            'contact_id' => $this->contact->id,
            'name' => 'Asked for a renewal quote',
            'type' => LogVisibility::Public,
            'created_by' => $this->actor->id,
        ]);
        $this->llm->data = $this->summaryData();

        $this->api()->postJson("/api/contact/{$this->contact->id}/ai/summary")
            ->assertCreated()
            ->assertJsonPath('data.type', 'summary')
            ->assertJsonPath('data.content.summary', 'Long-standing customer.')
            ->assertJsonPath('data.content.next_steps.0', 'Send the renewal quote')
            ->assertJsonPath('data.provider', 'fake')
            ->assertJsonPath('data.created_by.id', $this->actor->id);

        $this->assertDatabaseHas('ai_generations', [
            'contact_id' => $this->contact->id,
            'type' => 'summary',
            'input_tokens' => 120,
            'output_tokens' => 40,
            'created_by' => $this->actor->id,
        ]);
        $prompt = $this->llm->lastRequest()->prompt;
        $this->assertStringContainsString('Acme Corp', $prompt);
        $this->assertStringContainsString('Asked for a renewal quote', $prompt);
        $this->assertStringContainsString('Write every text value in English.', $prompt);
        $this->assertSame(['summary', 'highlights', 'risks', 'next_steps'], $this->llm->lastRequest()->schema['required']);
    }

    public function test_show_returns_only_the_latest_generation_of_the_user(): void
    {
        $url = "/api/contact/{$this->contact->id}/ai/summary";
        $this->api()->getJson($url)->assertOk()->assertJsonPath('data', null);

        $this->llm->data = $this->summaryData('First.');
        $this->api()->postJson($url)->assertCreated();
        $this->llm->data = $this->summaryData('Second.');
        $this->api()->postJson($url)->assertCreated();

        $this->api()->getJson($url)->assertOk()->assertJsonPath('data.content.summary', 'Second.');
        $this->api()->getJson("/api/contact/{$this->contact->id}/ai/opportunities")->assertJsonPath('data', null);

        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $this->api($otherAdmin)->getJson($url)->assertOk()->assertJsonPath('data', null);
    }

    public function test_contact_not_visible_to_the_user_is_not_found(): void
    {
        $seller = User::factory()->create(['role' => 'user']);
        $this->grantPermission($seller, 'GET_CONTACT_ID_AI', 'POST_CONTACT_ID_AI');

        $this->api($seller)->getJson("/api/contact/{$this->contact->id}/ai/summary")->assertNotFound();
        $this->api($seller)->postJson("/api/contact/{$this->contact->id}/ai/summary")->assertNotFound();
        $this->assertNull($this->llm->lastRequest());
    }

    public function test_private_notes_of_other_users_are_not_sent_to_the_model(): void
    {
        $seller = User::factory()->create(['role' => 'user']);
        $this->grantPermission($seller, 'POST_CONTACT_ID_AI');
        $this->contact->update(['user_id' => $seller->id]);
        ContactLog::factory()->create([
            'contact_id' => $this->contact->id, 'name' => 'Public visit note',
            'type' => LogVisibility::Public, 'created_by' => $this->actor->id,
        ]);
        ContactLog::factory()->create([
            'contact_id' => $this->contact->id, 'name' => 'Private manager note',
            'type' => LogVisibility::Private, 'created_by' => $this->actor->id,
        ]);
        $this->llm->data = $this->summaryData();

        $this->api($seller)->postJson("/api/contact/{$this->contact->id}/ai/summary")->assertCreated();

        $this->assertStringContainsString('Public visit note', $this->llm->lastRequest()->prompt);
        $this->assertStringNotContainsString('Private manager note', $this->llm->lastRequest()->prompt);
    }

    public function test_opportunity_suggestions_drop_unknown_products(): void
    {
        $product = Product::query()->create([
            'type' => 'service',
            'name' => 'Premium support',
            'slug' => 'premium-support',
            'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
            'price_unit' => 500,
        ]);
        $this->llm->data = ['suggestions' => [
            $this->opportunity('Upgrade to premium support', $product->id),
            $this->opportunity('Made-up product', 999999),
        ]];

        $this->api()->postJson("/api/contact/{$this->contact->id}/ai/opportunities")
            ->assertCreated()
            ->assertJsonPath('data.content.suggestions.0.product_id', $product->id)
            ->assertJsonPath('data.content.suggestions.1.product_id', null)
            ->assertJsonPath('data.content.suggestions.1.title', 'Made-up product');

        $this->assertStringContainsString("product_id {$product->id}: Premium support", $this->llm->lastRequest()->prompt);
    }

    public function test_event_suggestions_keep_valid_types_and_future_dates_and_use_the_base_event(): void
    {
        $call = $this->createEvent('Discovery call', 'call', 'EV_COMPLETED');
        $emailTypeId = EventType::query()->where('code', 'email')->value('id');
        $this->llm->data = ['suggestions' => [
            $this->eventSuggestion($emailTypeId, now()->addDays(2)->toIso8601String(), ['subject' => 'Next steps', 'body' => 'Hi...']),
            $this->eventSuggestion(999999, now()->addDays(2)->toIso8601String()),
            $this->eventSuggestion($emailTypeId, now()->subDay()->toIso8601String()),
        ]];

        $this->api()->postJson("/api/contact/{$this->contact->id}/ai/events", ['event_id' => $call->id])
            ->assertCreated()
            ->assertJsonPath('data.event_id', $call->id)
            ->assertJsonCount(1, 'data.content.suggestions')
            ->assertJsonPath('data.content.suggestions.0.event_type_id', $emailTypeId)
            ->assertJsonPath('data.content.suggestions.0.draft.subject', 'Next steps');

        $prompt = $this->llm->lastRequest()->prompt;
        $this->assertStringContainsString('Base event for the follow-up', $prompt);
        $this->assertStringContainsString('Discovery call', $prompt);
        $this->assertStringContainsString("event_type_id {$emailTypeId}: Email", $prompt);
    }

    public function test_event_id_is_validated(): void
    {
        $other = Contact::factory()->create(['user_id' => $this->actor->id]);
        $foreignCall = $this->createEvent('Other call', 'call', 'EV_COMPLETED', $other);
        $ownCall = $this->createEvent('Own call', 'call', 'EV_COMPLETED');

        $this->api()->postJson("/api/contact/{$this->contact->id}/ai/events", ['event_id' => $foreignCall->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('event_id');
        $this->api()->postJson("/api/contact/{$this->contact->id}/ai/summary", ['event_id' => $ownCall->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('event_id');
        $this->assertNull($this->llm->lastRequest());
    }

    public function test_provider_failure_returns_503_in_the_user_language(): void
    {
        $this->actor->update(['language' => Language::Spanish]);
        $this->llm->exception = new LlmException('down');

        $this->api()->postJson("/api/contact/{$this->contact->id}/ai/summary")
            ->assertStatus(503)
            ->assertJsonPath('message', 'El servicio de IA no está disponible en este momento.');

        $this->assertDatabaseCount('ai_generations', 0);
        $this->assertStringContainsString('Write every text value in Spanish.', $this->llm->lastRequest()->prompt);
    }

    /**
     * @return array<string, mixed>
     */
    private function summaryData(string $summary = 'Long-standing customer.'): array
    {
        return ['summary' => $summary, 'highlights' => [], 'risks' => [], 'next_steps' => ['Send the renewal quote']];
    }

    /**
     * @return array<string, mixed>
     */
    private function opportunity(string $title, int $productId): array
    {
        return [
            'title' => $title, 'rationale' => 'History', 'product_id' => $productId,
            'estimated_amount' => 500, 'confidence' => 'medium',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $draft
     * @return array<string, mixed>
     */
    private function eventSuggestion(int $typeId, string $startAt, ?array $draft = null): array
    {
        return [
            'event_type_id' => $typeId, 'name' => 'Follow up', 'description' => 'Recap', 'direction' => 'outbound',
            'suggested_start_at' => $startAt, 'rationale' => 'After the call', 'priority' => 'high', 'draft' => $draft,
        ];
    }

    private function createEvent(string $name, string $typeCode, string $statusCode, ?Contact $contact = null): Event
    {
        return Event::query()->create([
            'slug' => 'EV-'.fake()->unique()->numerify('#####'),
            'contact_id' => ($contact ?? $this->contact)->id,
            'name' => $name,
            'event_type_id' => EventType::query()->where('code', $typeCode)->value('id'),
            'status_id' => Status::query()->where('code', $statusCode)->value('id'),
            'start_at' => now()->subDay(),
            'notes' => 'Customer wants a proposal by Friday.',
            'user_id' => $this->actor->id,
            'created_by' => $this->actor->id,
        ]);
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->actor)->createToken('api')->plainTextToken);
    }
}

class FakeLlmClient implements LlmClient
{
    /** @var array<string, mixed> */
    public array $data = [];

    public ?LlmException $exception = null;

    /** @var list<LlmRequest> */
    public array $requests = [];

    public function generate(LlmRequest $request): LlmResponse
    {
        $this->requests[] = $request;

        if ($this->exception !== null) {
            throw $this->exception;
        }

        return new LlmResponse(json_encode($this->data), $this->data, 'fake', 'fake-model', 120, 40);
    }

    public function lastRequest(): ?LlmRequest
    {
        return $this->requests === [] ? null : $this->requests[array_key_last($this->requests)];
    }
}
