<?php

namespace App\Services\Llm;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIStatusException;
use Illuminate\Support\Facades\Log;

final class AnthropicLlmClient implements LlmClient
{
    /**
     * @param  array{api_key: ?string, model: string, effort: string, max_tokens: int}  $config
     */
    public function __construct(
        private array $config,
        private int $timeout,
        private ?Client $client = null,
    ) {}

    public function generate(LlmRequest $request): LlmResponse
    {
        try {
            $message = $this->client()->beta->messages->create(
                maxTokens: $request->maxTokens ?? $this->config['max_tokens'],
                messages: [['role' => 'user', 'content' => $request->prompt]],
                model: $this->config['model'],
                // On a safety decline the API retries on the recommended fallback model instead of refusing.
                fallbacks: 'default',
                outputConfig: $this->outputConfig($request),
                system: $request->system,
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (AnthropicException $exception) {
            Log::warning('Anthropic request failed.', [
                'status' => $exception instanceof APIStatusException ? $exception->status : null,
                'error' => $exception->getMessage(),
            ]);

            throw new LlmException('Anthropic request failed.', previous: $exception);
        }

        return $this->toResponse($message, $request);
    }

    private function client(): Client
    {
        if (empty($this->config['api_key'])) {
            throw new LlmException('ANTHROPIC_API_KEY is not configured.');
        }

        return $this->client ??= new Client(
            apiKey: $this->config['api_key'],
            requestOptions: ['timeout' => $this->timeout],
        );
    }

    /**
     * Thinking is always adaptive on current Opus models; effort is the depth control.
     *
     * @return array<string, mixed>
     */
    private function outputConfig(LlmRequest $request): array
    {
        $config = ['effort' => $this->config['effort']];

        if ($request->schema !== null) {
            $config['format'] = ['type' => 'json_schema', 'schema' => $request->schema];
        }

        return $config;
    }

    private function toResponse(BetaMessage $message, LlmRequest $request): LlmResponse
    {
        if (in_array($message->stopReason, ['refusal', 'max_tokens'], true)) {
            Log::warning('Anthropic response was not usable.', [
                'stop_reason' => $message->stopReason,
                'category' => $message->stopDetails?->category,
            ]);

            throw new LlmException("Anthropic stopped with reason {$message->stopReason}.");
        }

        $text = '';

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text = $block->text;
                break;
            }
        }

        return new LlmResponse(
            text: $text,
            data: $request->schema === null ? null : LlmResponse::decodeJson($text),
            provider: 'anthropic',
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
        );
    }
}
