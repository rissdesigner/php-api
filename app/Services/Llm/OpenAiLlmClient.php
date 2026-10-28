<?php

namespace App\Services\Llm;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Also serves APIs compatible with OpenAI chat completions (Gemini, Ollama) through the configured url.
 */
final class OpenAiLlmClient implements LlmClient
{
    /**
     * @param  array{api_key: ?string, url: string, model: ?string, max_tokens: ?int}  $config
     */
    public function __construct(
        private array $config,
        private int $timeout,
        private string $provider = 'openai',
    ) {}

    public function generate(LlmRequest $request): LlmResponse
    {
        if (empty($this->config['api_key']) || empty($this->config['model'])) {
            throw new LlmException("The API key and model of the {$this->provider} driver must be configured.");
        }

        try {
            $response = Http::withToken($this->config['api_key'])
                ->acceptJson()
                ->timeout($this->timeout)
                ->post("{$this->config['url']}/chat/completions", $this->payload($request));
        } catch (ConnectionException $exception) {
            Log::warning("LLM request to {$this->provider} failed.", ['error' => $exception->getMessage()]);

            throw new LlmException("LLM request to {$this->provider} failed.", previous: $exception);
        }

        return $this->toResponse($response, $request);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(LlmRequest $request): array
    {
        $payload = [
            'model' => $this->config['model'],
            'messages' => [
                ['role' => 'system', 'content' => $request->system],
                ['role' => 'user', 'content' => $request->prompt],
            ],
        ];

        // Not every compatible API documents this field, so it is only sent when a limit is configured.
        $maxTokens = $request->maxTokens ?? $this->config['max_tokens'];

        if ($maxTokens !== null) {
            $payload['max_completion_tokens'] = $maxTokens;
        }

        if ($request->schema !== null) {
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'response', 'strict' => true, 'schema' => $request->schema],
            ];
        }

        return $payload;
    }

    private function toResponse(Response $response, LlmRequest $request): LlmResponse
    {
        $choice = $response->json('choices.0');
        $text = $choice['message']['content'] ?? null;

        if (! $response->successful() || ! is_string($text) || ($choice['finish_reason'] ?? null) === 'length') {
            Log::warning("LLM response from {$this->provider} was not usable.", [
                'status' => $response->status(),
                'finish_reason' => $choice['finish_reason'] ?? null,
                'refusal' => $choice['message']['refusal'] ?? null,
                // Error bodies differ between compatible APIs, so keep the raw text instead of one JSON path.
                'error' => $response->successful() ? null : Str::limit($response->body(), 500),
            ]);

            throw new LlmException("LLM response from {$this->provider} was not usable.");
        }

        return new LlmResponse(
            text: $text,
            data: $request->schema === null ? null : LlmResponse::decodeJson($text),
            provider: $this->provider,
            model: (string) $response->json('model', $this->config['model']),
            inputTokens: (int) $response->json('usage.prompt_tokens', 0),
            outputTokens: (int) $response->json('usage.completion_tokens', 0),
        );
    }
}
