<?php

namespace Tests\Feature;

use App\Enums\AiMessageRole;
use App\Enums\Language;
use App\Models\AiConversation;
use App\Models\Contact;
use App\Models\User;
use App\Services\Llm\LlmClient;
use App\Services\Llm\LlmException;
use App\Services\Llm\LlmRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Fakes\FakeLlmClient;
use Tests\Feature\Concerns\BuildsRagRecords;
use Tests\Feature\Concerns\BuildsSalesGoalRecords;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use BuildsRagRecords, BuildsSalesGoalRecords, RefreshDatabase;

    private const QUESTION = 'What objections has Acme raised?';

    private User $admin;

    private User $seller;

    private Contact $acme;

    private FakeLlmClient $llm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-03 12:00:00'));
        $this->fakeRagIndex();
        $this->llm = new FakeLlmClient;
        $this->app->instance(LlmClient::class, $this->llm);
        $this->admin = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $this->seller = User::factory()->create(['role' => 'user', 'language' => Language::English]);
        $this->grantPermission($this->seller, 'GET_ASSISTANT_CONVERSATIONS', 'POST_ASSISTANT_CONVERSATION', 'DELETE_ASSISTANT_CONVERSATION_ID');
        $this->acme = Contact::factory()->create(['user_id' => $this->seller->id, 'name' => 'Acme Corp']);
    }

    public function test_routes_require_authentication_and_permission(): void
    {
        $this->getJson('/api/assistant/conversations')->assertUnauthorized();
        $this->postJson('/api/assistant/conversation', ['question' => self::QUESTION])->assertUnauthorized();

        $this->api(User::factory()->create(['role' => 'user']))
            ->postJson('/api/assistant/conversation', ['question' => self::QUESTION])
            ->assertForbidden();
        $this->assertSame([], $this->llm->requests);
    }

    public function test_the_answer_cites_notes_events_and_pdf_pages(): void
    {
        Storage::fake('public');
        $log = $this->note($this->acme, $this->seller, 'Pricing call', 'Acme objects that the price is too high.');
        $this->event($this->acme, $this->seller, 'Follow-up meeting', 'Acme objects to the implementation weeks.');
        $pdf = $this->proposalPdf($log);
        $this->llm->replies = [
            ['steps' => [$this->step('search_records', 'Acme objects price implementation weeks', 'Acme')]],
            fn (LlmRequest $request): string => 'Acme objects to the price and the timing '.$this->citeAll($request).'. See also [99].',
        ];

        $response = $this->ask(self::QUESTION)->assertCreated()
            ->assertJsonPath('data.role', 'assistant')
            ->assertJsonPath('data.tools', ['search_records'])
            ->assertJsonPath('data.provider', 'fake');

        $this->assertStringNotContainsString('[99]', $response->json('data.content'));
        $citations = collect($response->json('data.citations'));
        $this->assertSame(range(1, $citations->count()), $citations->pluck('ref')->all());
        $this->assertEqualsCanonicalizing(['contact_log', 'event', 'attachment'], $citations->pluck('type')->unique()->all());
        $this->assertSame(['id' => $this->acme->id, 'name' => 'Acme Corp'], $citations->first()['contact']);
        $page = $citations->firstWhere('page', 2);
        $this->assertSame([$pdf->id, $log->id, 'Propuesta Acme.pdf'], [$page['id'], $page['contact_log_id'], $page['title']]);
        $this->assertStringEndsWith($pdf->path, $page['file_url']);

        [$router, $answer] = $this->llm->requests;
        $this->assertSame(['search_records'], $router->schema['properties']['steps']['items']['properties']['tool']['enum']);
        $this->assertStringContainsString('<source ref="1" type="', $answer->prompt);
        $this->assertStringContainsString('Write the answer in English.', $answer->prompt);
        $this->assertSame(['Acme objects price implementation weeks'], end($this->embeddings->calls));
        $this->assertDatabaseHas('ai_conversations', ['user_id' => $this->seller->id, 'title' => self::QUESTION]);
        $this->assertDatabaseHas('ai_messages', ['role' => 'assistant', 'input_tokens' => 240, 'output_tokens' => 80]);
        $this->assertDatabaseCount('ai_messages', 2);
    }

    public function test_overdue_and_top_customers_use_the_metrics_of_the_seller(): void
    {
        $this->grantPermission($this->seller, 'DASHBOARD_VIEW');
        $mine = $this->createInvoice($this->seller, 'INV_ISSUED', null, '1160.00');
        $mine->forceFill(['due_date' => '2026-09-01'])->save();
        $others = $this->createInvoice(User::factory()->create(['role' => 'user']), 'INV_ISSUED', null, '5000.00');
        $others->forceFill(['due_date' => '2026-09-01'])->save();
        $this->llm->replies = [
            ['steps' => [$this->step('overdue_customers', limit: 10)]],
            fn (LlmRequest $request): string => 'One customer is overdue '.$this->citeAll($request).'.',
        ];

        $first = $this->ask('Who are the customers with overdue invoices?')->assertCreated()
            ->assertJsonPath('data.citations.0.type', 'contact')
            ->assertJsonPath('data.citations.0.id', $mine->contact_id)
            ->assertJsonCount(1, 'data.citations');

        $prompt = $this->llm->lastRequest()->prompt;
        $name = Contact::query()->find($mine->contact_id)->name;
        $this->assertStringContainsString('<data tool="overdue_customers" as_of="2026-11-03" currency="MXN">', $prompt);
        $this->assertStringContainsString("[1] {$name}: 1 overdue invoices, overdue balance 1160.00, oldest due date 2026-09-01 (63 days overdue)", $prompt);
        $this->assertStringNotContainsString(Contact::query()->find($others->contact_id)->name, $prompt);

        $this->llm->replies = [
            ['steps' => [$this->step('top_customers')]],
            fn (LlmRequest $request): string => 'Your best customer '.$this->citeAll($request).'.',
        ];
        $this->ask('And who bought the most?', $first->json('data.conversation_id'))->assertCreated();

        $prompt = $this->llm->lastRequest()->prompt;
        $this->assertStringContainsString('<data tool="top_customers" period="all history" currency="MXN">', $prompt);
        $this->assertStringContainsString("[1] {$name}: invoiced 1160.00, paid 0.00", $prompt);
    }

    public function test_metrics_need_the_dashboard_permission(): void
    {
        $this->llm->replies = [['steps' => [$this->step('overdue_customers')]]];

        $this->ask('Who are the debtors?')->assertCreated()
            ->assertJsonPath('data.content', 'I can only answer questions about the notes, events, documents and sales metrics of the CRM.')
            ->assertJsonPath('data.tools', []);

        $this->assertCount(1, $this->llm->requests);
    }

    public function test_follow_up_questions_send_the_conversation_to_the_router(): void
    {
        $this->note($this->acme, $this->seller, 'Pricing call', 'Acme objects that the price is too high.');
        $this->llm->replies = [
            ['steps' => [$this->step('search_records', 'Acme objections')]],
            fn (LlmRequest $request): string => 'The price is too high '.$this->citeAll($request).'.',
            ['steps' => [$this->step('search_records', 'Acme price objection in the last call')]],
            'Same objection.',
        ];

        $conversationId = $this->ask(self::QUESTION)->json('data.conversation_id');
        $this->ask('And in the last call?', $conversationId)->assertCreated();

        $router = $this->llm->requests[2];
        $this->assertStringContainsString(
            "## Conversation so far\nuser: ".self::QUESTION."\nassistant: The price is too high.",
            $router->prompt
        );
        $this->assertSame(['Acme price objection in the last call'], end($this->embeddings->calls));
        $this->assertDatabaseCount('ai_messages', 4);
    }

    public function test_the_contact_name_narrows_the_search_to_matching_visible_contacts(): void
    {
        $pena = Contact::factory()->create(['user_id' => $this->seller->id, 'name' => 'Constructora Peña']);
        $this->note($pena, $this->seller, 'Peña price', 'Price discussion.');
        $this->note($this->acme, $this->seller, 'Acme price', 'Price discussion.');
        $this->llm->replies = [['steps' => [$this->step('search_records', 'price discussion', 'pena')]], 'Answer.'];

        $this->ask('What did Pena say about the price?')->assertCreated();

        $this->assertStringContainsString('Peña price', $this->llm->lastRequest()->prompt);
        $this->assertStringNotContainsString('Acme price', $this->llm->lastRequest()->prompt);
    }

    public function test_an_unknown_contact_name_is_not_searched_across_other_contacts(): void
    {
        $this->note($this->acme, $this->seller, 'Acme price', 'Price discussion.');
        Contact::factory()->create(['name' => 'Penaa']);
        $this->llm->replies = [['steps' => [$this->step('search_records', 'price discussion', 'Penaa')]]];

        $this->ask('What did Penaa say about the price?')->assertCreated()
            ->assertJsonPath('data.content', 'No contact named Penaa exists in the records you can access.')
            ->assertJsonPath('data.citations', [])
            ->assertJsonPath('data.tools', ['search_records']);

        $this->assertCount(1, $this->llm->requests);
        $this->assertNotContains(['price discussion'], $this->embeddings->calls);

        $this->seller->update(['language' => Language::Spanish]);
        $this->llm->replies = [['steps' => [$this->step('search_records', 'price discussion', 'Penaa')]]];

        $this->ask('¿Qué dijo Penaa del precio?')
            ->assertJsonPath('data.content', 'No existe un contacto llamado Penaa en los registros a los que tienes acceso.');
    }

    public function test_a_conversation_started_from_a_contact_only_searches_that_contact(): void
    {
        $beta = Contact::factory()->create(['user_id' => $this->seller->id, 'name' => 'Beta SA']);
        $this->note($beta, $this->seller, 'Beta price', 'Price discussion.');
        $this->note($this->acme, $this->seller, 'Acme price', 'Price discussion.');
        $this->llm->replies = [['steps' => [$this->step('search_records', 'price discussion')]], 'Answer.'];

        $this->api($this->seller)
            ->postJson('/api/assistant/conversation', ['question' => 'Price?', 'contact_id' => $beta->id])
            ->assertCreated();

        $this->assertStringContainsString('Beta price', $this->llm->lastRequest()->prompt);
        $this->assertStringNotContainsString('Acme price', $this->llm->lastRequest()->prompt);

        $hidden = Contact::factory()->create();
        $this->api($this->seller)
            ->postJson('/api/assistant/conversation', ['question' => 'Price?', 'contact_id' => $hidden->id])
            ->assertNotFound();
    }

    public function test_without_sources_the_answer_is_not_generated(): void
    {
        $this->llm->replies = [['steps' => [$this->step('search_records', 'objections')]]];

        $this->ask(self::QUESTION)->assertCreated()
            ->assertJsonPath('data.content', 'I could not find information about that in the records you can access.')
            ->assertJsonPath('data.citations', []);

        $this->assertCount(1, $this->llm->requests);
    }

    public function test_an_answer_that_cites_nothing_is_discarded_when_sources_were_available(): void
    {
        $this->note($this->acme, $this->seller, 'Pricing call', 'The price is too high.');
        $this->llm->replies = [
            ['steps' => [$this->step('search_records', 'price is too high', 'Acme')]],
            'The tax id is XAXX010101000. See also [99].',
        ];

        $this->ask('What is the tax id of Acme?')->assertCreated()
            ->assertJsonPath('data.content', 'I could not find information about that in the records you can access.')
            ->assertJsonPath('data.citations', []);

        $this->assertCount(2, $this->llm->requests);
    }

    public function test_an_empty_metric_can_be_answered_without_citations(): void
    {
        $this->grantPermission($this->seller, 'DASHBOARD_VIEW');
        $this->llm->replies = [
            ['steps' => [$this->step('overdue_customers')]],
            'There are no overdue customers.',
        ];

        $this->ask('Who owes us money?')->assertCreated()
            ->assertJsonPath('data.content', 'There are no overdue customers.')
            ->assertJsonPath('data.citations', []);
    }

    public function test_answers_follow_the_language_of_the_user(): void
    {
        $this->seller->update(['language' => Language::Spanish]);
        $this->llm->replies = [['steps' => [$this->step('search_records', 'objections')]]];

        $this->ask(self::QUESTION)
            ->assertJsonPath('data.content', 'No encontré información sobre eso en los registros a los que tienes acceso.');

        $this->note($this->acme, $this->seller, 'Pricing call', 'Acme objections.');
        $this->llm->replies = [['steps' => [$this->step('search_records', 'objections')]], 'Respuesta.'];
        $this->ask(self::QUESTION);

        $this->assertStringContainsString('Write the answer in Spanish.', $this->llm->lastRequest()->prompt);
    }

    public function test_provider_failure_returns_503_and_saves_nothing(): void
    {
        $this->llm->exception = new LlmException('down');

        $this->ask(self::QUESTION)->assertStatus(503);

        $this->assertDatabaseCount('ai_conversations', 0);
        $this->assertDatabaseCount('ai_messages', 0);
    }

    public function test_conversations_are_listed_shown_and_deleted_only_by_their_owner(): void
    {
        $this->llm->replies = [['steps' => []]];
        $id = $this->ask('Hello')->json('data.conversation_id');
        $otherSeller = User::factory()->create(['role' => 'user']);
        $this->grantPermission($otherSeller, 'GET_ASSISTANT_CONVERSATIONS', 'POST_ASSISTANT_CONVERSATION', 'DELETE_ASSISTANT_CONVERSATION_ID');

        $this->api($otherSeller)->getJson("/api/assistant/conversation/{$id}")->assertNotFound();
        $this->api($otherSeller)->postJson("/api/assistant/conversation/{$id}/message", ['question' => 'Hi'])->assertNotFound();
        $this->api($otherSeller)->deleteJson("/api/assistant/conversation/{$id}")->assertNotFound();
        $this->api($otherSeller)->getJson('/api/assistant/conversations')->assertOk()->assertJsonCount(0, 'data');

        $this->api($this->seller)->getJson('/api/assistant/conversations')->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.title', 'Hello');
        $this->api($this->seller)->getJson("/api/assistant/conversation/{$id}")->assertOk()
            ->assertJsonPath('data.messages.0.role', 'user')
            ->assertJsonPath('data.messages.1.role', 'assistant');
        $this->api($this->seller)->deleteJson("/api/assistant/conversation/{$id}")->assertOk();

        $this->assertDatabaseCount('ai_conversations', 0);
        $this->assertDatabaseCount('ai_messages', 0);
        $this->assertFalse(AiConversation::query()->whereKey($id)->exists());
    }

    public function test_conversations_are_searched_by_question_or_answer(): void
    {
        $meeting = $this->conversation($this->seller, '¿Qué se acordó en la última reunión?', 'Enviar la propuesta el lunes.');
        $pricing = $this->conversation($this->seller, 'What objections has Acme raised?', 'They find the price 50% too high.');
        $this->conversation(User::factory()->create(['role' => 'user']), 'Price objections', 'The price is too high.');

        $this->assertSame([$pricing->id], $this->searchConversations('objections'));
        $this->assertSame([$pricing->id], $this->searchConversations('PRICE'));
        $this->assertSame([$meeting->id], $this->searchConversations('reunion'));
        $this->assertSame([$meeting->id], $this->searchConversations('propuesta'));
        $this->assertSame([$pricing->id], $this->searchConversations('50%'));
        $this->assertSame([], $this->searchConversations('5_%'));
        $this->assertSame([$pricing->id, $meeting->id], $this->searchConversations(''));

        $this->api($this->seller)
            ->getJson('/api/assistant/conversations?'.http_build_query(['filter' => ['search' => str_repeat('a', 256)]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.search');
        $this->api($this->seller)
            ->getJson('/api/assistant/conversations?'.http_build_query(['filter' => ['title' => 'Acme']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.title');
    }

    public function test_contact_id_is_only_accepted_when_starting_a_conversation(): void
    {
        $this->llm->replies = [['steps' => []]];
        $id = $this->ask('Hello')->json('data.conversation_id');

        $this->api($this->seller)
            ->postJson("/api/assistant/conversation/{$id}/message", ['question' => 'Hi', 'contact_id' => $this->acme->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_id');
        $this->api($this->seller)->postJson('/api/assistant/conversation', ['question' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('question');
    }

    /**
     * @return array<string, mixed>
     */
    private function step(string $tool, ?string $query = null, ?string $contactName = null, ?int $limit = null): array
    {
        return [
            'tool' => $tool, 'query' => $query, 'contact_name' => $contactName,
            'date_from' => null, 'date_to' => null, 'limit' => $limit,
        ];
    }

    /**
     * Cites every source and data row of the prompt, as a model that uses all of them would.
     */
    private function citeAll(LlmRequest $request): string
    {
        preg_match_all('/<source ref="(\d+)"|^\[(\d+)\]/m', $request->prompt, $matches);

        return collect([...$matches[1], ...$matches[2]])->filter()->map(fn (string $ref): string => "[{$ref}]")->implode('');
    }

    private function conversation(User $user, string $question, string $answer): AiConversation
    {
        $conversation = AiConversation::query()->create(['user_id' => $user->id, 'title' => $question]);
        $conversation->messages()->createMany([
            ['role' => AiMessageRole::User, 'content' => $question],
            ['role' => AiMessageRole::Assistant, 'content' => $answer],
        ]);

        return $conversation;
    }

    /**
     * @return list<int>
     */
    private function searchConversations(string $text): array
    {
        return $this->api($this->seller)
            ->getJson('/api/assistant/conversations?'.http_build_query(['filter' => ['search' => $text]]))
            ->assertOk()
            ->json('data.*.id');
    }

    private function ask(string $question, ?int $conversationId = null): TestResponse
    {
        $url = $conversationId === null ? '/api/assistant/conversation' : "/api/assistant/conversation/{$conversationId}/message";

        return $this->api($this->seller)->postJson($url, ['question' => $question]);
    }

    private function api(?User $user = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->admin)->createToken('api')->plainTextToken);
    }
}
