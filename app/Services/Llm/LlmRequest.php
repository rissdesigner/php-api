<?php

namespace App\Services\Llm;

final readonly class LlmRequest
{
    /**
     * @param  array<string, mixed>|null  $schema  JSON schema the response must follow; null for free text.
     */
    public function __construct(
        public string $system,
        public string $prompt,
        public ?array $schema = null,
        public ?int $maxTokens = null,
    ) {}
}
