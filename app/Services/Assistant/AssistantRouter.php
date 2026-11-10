<?php

namespace App\Services\Assistant;

use App\Enums\AssistantTool;
use App\Services\Llm\LlmClient;
use App\Services\Llm\LlmRequest;
use App\Services\Llm\LlmResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * First step of every question: the model picks the tools that provide the data and the code runs them.
 * Figures come from predefined queries, never from SQL written by the model, so permissions always apply.
 */
class AssistantRouter
{
    private const SYSTEM = 'You plan how the assistant of a CRM answers a question. Do not answer it: choose the tools '
        .'that provide the records or figures it needs, with their parameters. Totals, rankings and balances always '
        .'come from a metrics tool, never from searching notes. Use the conversation to resolve follow-up questions.';

    public function __construct(private LlmClient $llm) {}

    /**
     * @param  list<AssistantTool>  $tools  The tools the user is allowed to use.
     * @return array{steps: list<array<string, mixed>>, response: LlmResponse}
     */
    public function plan(string $question, string $transcript, array $tools): array
    {
        $response = $this->llm->generate(new LlmRequest(
            system: self::SYSTEM,
            prompt: $this->prompt($question, $transcript, $tools),
            schema: $this->schema($tools),
        ));

        return [
            'steps' => $this->sanitize($response->data['steps'] ?? [], $question, $tools),
            'response' => $response,
        ];
    }

    /**
     * @param  list<AssistantTool>  $tools
     */
    private function prompt(string $question, string $transcript, array $tools): string
    {
        $parts = ["## Tools\n".implode("\n", array_map(
            fn (AssistantTool $tool): string => "- {$tool->value}: {$tool->description()}",
            $tools
        ))];

        if ($transcript !== '') {
            $parts[] = "## Conversation so far\n".$transcript;
        }

        $parts[] = "## Question\n".$question;
        $parts[] = 'Today is '.now()->toDateString().'. Return at most '.config('rag.assistant.max_steps').' steps, '
            .'or no steps when the question is not about the CRM, such as a greeting. '
            .'Parameters that do not apply to a tool are null.';

        return implode("\n\n", $parts);
    }

    /**
     * @param  list<AssistantTool>  $tools
     * @return array<string, mixed>
     */
    private function schema(array $tools): array
    {
        return $this->object(['steps' => ['type' => 'array', 'items' => $this->object([
            'tool' => ['type' => 'string', 'enum' => array_map(fn (AssistantTool $tool): string => $tool->value, $tools)],
            'query' => ['type' => ['string', 'null']],
            'contact_name' => ['type' => ['string', 'null']],
            'date_from' => ['type' => ['string', 'null']],
            'date_to' => ['type' => ['string', 'null']],
            'limit' => ['type' => ['integer', 'null']],
        ])]]);
    }

    /**
     * Every property is required and no extra ones are allowed, as strict structured outputs expect.
     *
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    /**
     * Drops the tools the user cannot use and normalizes the parameters, whatever the model returned.
     *
     * @param  list<AssistantTool>  $tools
     * @return list<array{tool: AssistantTool, query: string, contact_name: ?string, date_from: ?Carbon, date_to: ?Carbon, limit: ?int}>
     */
    private function sanitize(mixed $steps, string $question, array $tools): array
    {
        $valid = [];

        foreach (is_array($steps) ? $steps : [] as $step) {
            $tool = is_array($step) ? AssistantTool::tryFrom((string) ($step['tool'] ?? '')) : null;

            if ($tool === null || ! in_array($tool, $tools, true)) {
                continue;
            }

            $query = trim((string) ($step['query'] ?? ''));
            $contactName = trim((string) ($step['contact_name'] ?? ''));

            $valid[] = [
                'tool' => $tool,
                'query' => Str::limit($query === '' ? $question : $query, 500, ''),
                'contact_name' => $contactName === '' ? null : Str::limit($contactName, 100, ''),
                'date_from' => $this->date($step['date_from'] ?? null),
                'date_to' => $this->date($step['date_to'] ?? null),
                'limit' => is_numeric($step['limit'] ?? null) ? max(1, min(20, (int) $step['limit'])) : null,
            ];
        }

        return array_slice($valid, 0, (int) config('rag.assistant.max_steps'));
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return is_string($value) && $value !== '' ? Carbon::parse($value)->startOfDay() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
