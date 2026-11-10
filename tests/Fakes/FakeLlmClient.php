<?php

namespace Tests\Fakes;

use App\Services\Llm\LlmClient;
use App\Services\Llm\LlmException;
use App\Services\Llm\LlmRequest;
use App\Services\Llm\LlmResponse;
use Closure;

class FakeLlmClient implements LlmClient
{
    /** @var array<string, mixed> */
    public array $data = [];

    /**
     * Replies used in order before falling back to $data: an array is structured data, a string is plain text
     * and a closure builds either from the request.
     *
     * @var list<array<string, mixed>|string|Closure>
     */
    public array $replies = [];

    public ?LlmException $exception = null;

    /** @var list<LlmRequest> */
    public array $requests = [];

    public function generate(LlmRequest $request): LlmResponse
    {
        $this->requests[] = $request;

        if ($this->exception !== null) {
            throw $this->exception;
        }

        $reply = $this->replies === [] ? $this->data : array_shift($this->replies);
        $reply = $reply instanceof Closure ? $reply($request) : $reply;

        return is_string($reply)
            ? new LlmResponse($reply, null, 'fake', 'fake-model', 120, 40)
            : new LlmResponse(json_encode($reply), $reply, 'fake', 'fake-model', 120, 40);
    }

    public function lastRequest(): ?LlmRequest
    {
        return $this->requests === [] ? null : $this->requests[array_key_last($this->requests)];
    }
}
