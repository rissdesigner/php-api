<?php

namespace App\Services\Llm;

final readonly class LlmResponse
{
    /**
     * @param  array<string, mixed>|null  $data  Decoded JSON when the request had a schema.
     */
    public function __construct(
        public string $text,
        public ?array $data,
        public string $provider,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public static function decodeJson(string $text): array
    {
        $data = json_decode($text, true);

        if (! is_array($data)) {
            throw new LlmException('The model response is not valid JSON.');
        }

        return $data;
    }
}
