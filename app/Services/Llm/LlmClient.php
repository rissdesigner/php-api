<?php

namespace App\Services\Llm;

interface LlmClient
{
    /**
     * @throws LlmException
     */
    public function generate(LlmRequest $request): LlmResponse;
}
