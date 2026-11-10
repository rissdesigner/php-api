<?php

namespace Tests\Feature;

use App\Services\Llm\EmbeddingClient;
use App\Services\Llm\LlmException;
use App\Services\Llm\OpenAiEmbeddingClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmbeddingClientTest extends TestCase
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/openai/embeddings';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'rag.embeddings.api_key' => 'gemini-key',
            'rag.embeddings.dimensions' => 3,
            'rag.embeddings.batch' => 2,
        ]);
    }

    public function test_texts_are_sent_in_batches_and_vectors_keep_their_order(): void
    {
        Http::fakeSequence(self::URL)
            // Gemini leaves `index` out of the first item.
            ->push(['data' => [['embedding' => [1, 0, 0]], ['index' => 1, 'embedding' => [0, 1, 0]]]])
            ->push(['data' => [['embedding' => [0, 0, 1]]]]);

        $vectors = app(EmbeddingClient::class)->embed(['one', 'two', 'three']);

        $this->assertSame([[1, 0, 0], [0, 1, 0], [0, 0, 1]], $vectors);
        $this->assertSame('gemini-embedding-001', app(EmbeddingClient::class)->model());
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer gemini-key')
            && $request['model'] === 'gemini-embedding-001'
            && $request['input'] === ['one', 'two']
            && $request['dimensions'] === 3);
    }

    public function test_errors_and_vectors_of_the_wrong_size_throw(): void
    {
        Http::fakeSequence(self::URL)
            ->push(['error' => ['message' => 'Quota exceeded']], 429)
            ->push(['data' => [['embedding' => [1, 0]]]]);

        foreach ([1, 2] as $attempt) {
            try {
                app(EmbeddingClient::class)->embed(['one']);
                $this->fail("Attempt {$attempt} should have thrown.");
            } catch (LlmException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_without_api_key_the_api_is_not_called(): void
    {
        $this->expectException(LlmException::class);

        (new OpenAiEmbeddingClient([...config('rag.embeddings'), 'api_key' => null], 5))->embed(['one']);
    }
}
