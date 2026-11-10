<?php

namespace App\Services\Llm;

interface EmbeddingClient
{
    /**
     * @param  list<string>  $texts
     * @return list<list<float>> One vector per text, in the same order.
     *
     * @throws LlmException
     */
    public function embed(array $texts): array;

    /**
     * Vectors of different models are not comparable, so every stored chunk records it.
     */
    public function model(): string;
}
