<?php

namespace Tests\Fakes;

use App\Services\Llm\EmbeddingClient;
use App\Services\Llm\LlmException;

/**
 * Each word lights one dimension, so the cosine similarity of two texts follows the words they share.
 */
class FakeEmbeddingClient implements EmbeddingClient
{
    /** @var list<list<string>> */
    public array $calls = [];

    /** @var list<LlmException> Thrown in order by the next calls. */
    public array $exceptions = [];

    public function embed(array $texts): array
    {
        $this->calls[] = $texts;

        if ($this->exceptions !== []) {
            throw array_shift($this->exceptions);
        }

        return array_map(fn (string $text): array => $this->vector($text), $texts);
    }

    public function model(): string
    {
        return 'fake-embedding';
    }

    /**
     * @return list<float>
     */
    private function vector(string $text): array
    {
        $vector = array_fill(0, (int) config('rag.embeddings.dimensions'), 0.0);
        // Keeps the vector from being zero, which has no cosine distance.
        $vector[0] = 0.01;

        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $vector[1 + crc32($word) % (count($vector) - 1)] += 1.0;
        }

        return $vector;
    }
}
