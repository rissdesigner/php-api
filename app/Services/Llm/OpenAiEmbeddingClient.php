<?php

namespace App\Services\Llm;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Serves any API compatible with OpenAI embeddings (OpenAI, Gemini, Ollama) through the configured url.
 */
final class OpenAiEmbeddingClient implements EmbeddingClient
{
    /**
     * @param  array{api_key: ?string, url: string, model: string, dimensions: int, batch: int}  $config
     */
    public function __construct(
        private array $config,
        private int $timeout,
    ) {}

    public function embed(array $texts): array
    {
        if (empty($this->config['api_key'])) {
            throw new LlmException('The API key of the embeddings provider must be configured.');
        }

        $vectors = [];

        foreach (array_chunk($texts, max(1, $this->config['batch'])) as $batch) {
            array_push($vectors, ...$this->request($batch));
        }

        return $vectors;
    }

    public function model(): string
    {
        return $this->config['model'];
    }

    /**
     * @param  list<string>  $batch
     * @return list<list<float>>
     */
    private function request(array $batch): array
    {
        try {
            $response = Http::withToken($this->config['api_key'])
                ->acceptJson()
                ->timeout($this->timeout)
                ->post("{$this->config['url']}/embeddings", [
                    'model' => $this->config['model'],
                    'input' => $batch,
                    'dimensions' => $this->config['dimensions'],
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Embedding request failed.', ['error' => $exception->getMessage()]);

            throw new LlmException('Embedding request failed.', previous: $exception);
        }

        // Gemini leaves `index` out of the first item, so the order of `data` is what matches the input.
        $vectors = array_column($response->json('data') ?? [], 'embedding');
        $usable = $response->successful()
            && count($vectors) === count($batch)
            && collect($vectors)->every(fn (mixed $vector): bool => is_array($vector) && count($vector) === $this->config['dimensions']);

        if (! $usable) {
            Log::warning('Embedding response was not usable.', [
                'status' => $response->status(),
                'error' => $response->successful() ? null : Str::limit($response->body(), 500),
            ]);

            // The status lets rag:index wait out a rate limit (429) instead of stopping.
            throw new LlmException('Embedding response was not usable.', $response->status());
        }

        return $vectors;
    }
}
