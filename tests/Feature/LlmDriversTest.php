<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Services\Llm\AnthropicLlmClient;
use App\Services\Llm\LlmClient;
use App\Services\Llm\LlmException;
use App\Services\Llm\LlmRequest;
use App\Services\Llm\OpenAiLlmClient;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Support\Facades\Http;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

class LlmDriversTest extends TestCase
{
    private const OPENAI_URL = 'https://api.openai.com/v1/chat/completions';

    private const GEMINI_URL = 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions';

    private const SCHEMA = [
        'type' => 'object',
        'properties' => ['summary' => ['type' => 'string']],
        'required' => ['summary'],
        'additionalProperties' => false,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'llm.providers.anthropic.api_key' => 'anthropic-key',
            'llm.providers.openai.api_key' => 'openai-key',
            'llm.providers.openai.model' => 'gpt-test',
            'llm.providers.gemini.api_key' => 'gemini-key',
            'llm.providers.gemini.model' => 'gemini-3.8-flash',
        ]);
    }

    public function test_the_driver_is_selected_from_config(): void
    {
        config(['llm.driver' => 'anthropic']);
        $this->assertInstanceOf(AnthropicLlmClient::class, app(LlmClient::class));

        config(['llm.driver' => 'openai']);
        $this->assertInstanceOf(OpenAiLlmClient::class, app(LlmClient::class));

        config(['llm.driver' => 'gemini']);
        $this->assertInstanceOf(OpenAiLlmClient::class, app(LlmClient::class));
    }

    public function test_gemini_uses_its_openai_compatible_endpoint(): void
    {
        config(['llm.driver' => 'gemini']);
        Http::fake([self::GEMINI_URL => Http::response([
            'model' => 'gemini-3.8-flash',
            'choices' => [['finish_reason' => 'stop', 'message' => ['content' => '{"summary":"Hola"}']]],
            'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 4],
        ])]);

        $response = app(LlmClient::class)->generate(new LlmRequest('System', 'Prompt', self::SCHEMA));

        $this->assertSame(['summary' => 'Hola'], $response->data);
        $this->assertSame(['gemini', 'gemini-3.8-flash'], [$response->provider, $response->model]);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer gemini-key')
            && $request['model'] === 'gemini-3.8-flash'
            && ! isset($request['max_completion_tokens'])
            && $request['response_format']['json_schema']['schema'] === self::SCHEMA);
    }

    public function test_openai_sends_a_strict_json_schema_and_maps_the_response(): void
    {
        Http::fake([self::OPENAI_URL => Http::response([
            'model' => 'gpt-test-2026',
            'choices' => [['finish_reason' => 'stop', 'message' => ['content' => '{"summary":"Hi"}']]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 3],
        ])]);

        $response = $this->openAi()->generate(new LlmRequest('System', 'Prompt', self::SCHEMA));

        $this->assertSame(['summary' => 'Hi'], $response->data);
        $this->assertSame(['openai', 'gpt-test-2026', 10, 3], [
            $response->provider, $response->model, $response->inputTokens, $response->outputTokens,
        ]);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer openai-key')
            && $request['model'] === 'gpt-test'
            && $request['messages'][0] === ['role' => 'system', 'content' => 'System']
            && $request['response_format']['json_schema']['strict'] === true
            && $request['response_format']['json_schema']['schema'] === self::SCHEMA);
    }

    public function test_openai_errors_and_truncated_responses_throw(): void
    {
        Http::fakeSequence(self::OPENAI_URL)
            ->push(['error' => ['message' => 'Rate limited']], 429)
            ->push(['choices' => [['finish_reason' => 'length', 'message' => ['content' => '{"summ']]]]);

        foreach ([1, 2] as $attempt) {
            try {
                $this->openAi()->generate(new LlmRequest('System', 'Prompt', self::SCHEMA));
                $this->fail("Attempt {$attempt} should have thrown.");
            } catch (LlmException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_openai_without_api_key_does_not_call_the_api(): void
    {
        config(['llm.providers.openai.api_key' => null]);

        $this->expectException(LlmException::class);

        $this->openAi()->generate(new LlmRequest('System', 'Prompt'));
    }

    public function test_anthropic_sends_structured_output_with_fallbacks_and_maps_the_response(): void
    {
        $transport = new FakePsrClient($this->anthropicMessage('end_turn', '{"summary":"Hola"}'));

        $response = $this->anthropic($transport)->generate(new LlmRequest('System', 'Prompt', self::SCHEMA));

        $this->assertSame(['summary' => 'Hola'], $response->data);
        $this->assertSame(['anthropic', 'claude-opus-5-5', 25, 7], [
            $response->provider, $response->model, $response->inputTokens, $response->outputTokens,
        ]);

        $request = $transport->requests[0];
        $body = json_decode((string) $request->getBody(), true);
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $this->assertSame('Bearer anthropic-key', $request->getHeaderLine('Authorization'));
        $this->assertSame('claude-opus-5-5', $body['model']);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame('System', $body['system']);
        $this->assertSame('medium', $body['output_config']['effort']);
        $this->assertSame(['type' => 'json_schema', 'schema' => self::SCHEMA], $body['output_config']['format']);
        $this->assertArrayNotHasKey('thinking', $body);
    }

    public function test_anthropic_refusal_throws(): void
    {
        $transport = new FakePsrClient($this->anthropicMessage('refusal', ''));

        $this->expectException(LlmException::class);

        $this->anthropic($transport)->generate(new LlmRequest('System', 'Prompt', self::SCHEMA));
    }

    public function test_anthropic_api_errors_throw(): void
    {
        $transport = new FakePsrClient(new PsrResponse(400, ['Content-Type' => 'application/json'], json_encode([
            'type' => 'error',
            'error' => ['type' => 'invalid_request_error', 'message' => 'Bad schema'],
        ])));

        $this->expectException(LlmException::class);

        $this->anthropic($transport)->generate(new LlmRequest('System', 'Prompt', self::SCHEMA));
    }

    public function test_anthropic_without_api_key_does_not_call_the_api(): void
    {
        config(['llm.providers.anthropic.api_key' => null]);

        $this->expectException(LlmException::class);

        (new AnthropicLlmClient(config('llm.providers.anthropic'), 5))->generate(new LlmRequest('System', 'Prompt'));
    }

    private function openAi(): OpenAiLlmClient
    {
        return new OpenAiLlmClient(config('llm.providers.openai'), 5);
    }

    private function anthropic(FakePsrClient $transport): AnthropicLlmClient
    {
        $client = new Client(
            apiKey: 'anthropic-key',
            requestOptions: ['transporter' => $transport, 'maxRetries' => 0],
        );

        return new AnthropicLlmClient(config('llm.providers.anthropic'), 5, $client);
    }

    private function anthropicMessage(string $stopReason, string $text): PsrResponse
    {
        return new PsrResponse(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => $text === '' ? [] : [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'stop_details' => $stopReason === 'refusal'
                ? ['type' => 'refusal', 'category' => null, 'explanation' => null]
                : null,
            'usage' => ['input_tokens' => 25, 'output_tokens' => 7],
        ]));
    }
}

class FakePsrClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    public function __construct(private ResponseInterface $response) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        return $this->response;
    }
}
