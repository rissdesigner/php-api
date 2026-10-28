<?php

namespace App\Services;

use App\Enums\AiInsightType;
use App\Models\AiGeneration;
use App\Models\Contact;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Product;
use App\Models\User;
use App\Services\Llm\LlmClient;
use App\Services\Llm\LlmRequest;
use Illuminate\Support\Carbon;
use Throwable;

class ContactInsightService
{
    private const SYSTEM = 'You are a sales assistant inside a CRM. You analyze the history of one contact '
        .'(notes, calls and other events, opportunities and invoices) and help the seller decide what to do next. '
        .'Base every statement on the history provided; do not invent facts, names, amounts or dates. '
        .'When the history is thin, say so briefly and keep suggestions modest. '
        .'Record ids are only for reference fields; never mention them in the text you write.';

    public function __construct(
        private LlmClient $llm,
        private ContactHistoryBuilder $history,
    ) {}

    /**
     * Stored results may include notes private to their author, so each user only gets back their own.
     */
    public function latest(Contact $contact, AiInsightType $type, User $actor): ?AiGeneration
    {
        return $contact->aiGenerations()
            ->where('type', $type)
            ->where('created_by', $actor->id)
            ->with('createdBy')
            ->latest()
            ->latest('id')
            ->first();
    }

    public function generate(Contact $contact, AiInsightType $type, User $actor, ?Event $base = null): AiGeneration
    {
        $response = $this->llm->generate(new LlmRequest(
            system: self::SYSTEM,
            prompt: $this->prompt($contact, $type, $actor, $base),
            schema: $this->schema($type),
        ));

        $generation = $contact->aiGenerations()->create([
            'event_id' => $base?->id,
            'type' => $type,
            'provider' => $response->provider,
            'model' => $response->model,
            'content' => $this->sanitize($type, $response->data ?? []),
            'input_tokens' => $response->inputTokens,
            'output_tokens' => $response->outputTokens,
            'created_by' => $actor->id,
        ]);

        return $generation->load('createdBy');
    }

    private function prompt(Contact $contact, AiInsightType $type, User $actor, ?Event $base): string
    {
        $parts = [$this->history->history($contact, $actor)];

        if ($type === AiInsightType::Opportunities) {
            $parts[] = $this->history->productCatalog();
        }

        if ($type === AiInsightType::Events) {
            $parts[] = $this->history->eventTypeCatalog();
            $parts[] = $this->history->openEvents($contact, $actor);

            if ($base !== null) {
                $parts[] = $this->history->eventDetail($base);
            }
        }

        $parts[] = '## Task'."\n".$this->task($type, $base !== null);
        $parts[] = 'Current date and time (UTC): '.now()->utc()->format('Y-m-d H:i l')."\n"
            .'Write every text value in '.(app()->getLocale() === 'es' ? 'Spanish' : 'English').'.';

        return implode("\n\n", $parts);
    }

    private function task(AiInsightType $type, bool $hasBase): string
    {
        return match ($type) {
            AiInsightType::Summary => 'Summarize the relationship with this contact for a seller who is about to call them. '
                .'`summary` is one or two short paragraphs; `highlights` are the key facts; `risks` are warning signs '
                .'(stalled deals, lost reasons, complaints, unanswered calls); `next_steps` are concrete actions.',
            AiInsightType::Opportunities => 'Suggest up to 5 new sales opportunities for this contact, such as repeat purchases, '
                .'upgrades, complementary products or reopening lost deals when the reason may no longer apply. '
                .'Use `product_id` only with ids from the product catalog, otherwise null. '
                .'`estimated_amount` is in the currency of the related product or past deals, or null when unknown. '
                .'Do not suggest opportunities that are already open.',
            AiInsightType::Events => 'Suggest up to 5 next actions (calls, emails, meetings or other event types) to move this contact forward. '
                .'Use only `event_type_id` values from the event types list and do not duplicate pending events. '
                .'`suggested_start_at` is a future UTC date and time in ISO 8601, during business hours. '
                .'For emails and follow-up messages, write `draft` with a ready-to-send subject and body addressed to the contact; '
                .'for other events `draft` is null. '
                .($hasBase ? 'Focus on the follow-up of the base event, using what happened in it.' : ''),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(AiInsightType $type): array
    {
        return match ($type) {
            AiInsightType::Summary => $this->object([
                'summary' => ['type' => 'string'],
                'highlights' => ['type' => 'array', 'items' => ['type' => 'string']],
                'risks' => ['type' => 'array', 'items' => ['type' => 'string']],
                'next_steps' => ['type' => 'array', 'items' => ['type' => 'string']],
            ]),
            AiInsightType::Opportunities => $this->suggestions([
                'title' => ['type' => 'string'],
                'rationale' => ['type' => 'string'],
                'product_id' => ['type' => ['integer', 'null']],
                'estimated_amount' => ['type' => ['number', 'null']],
                'confidence' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
            ]),
            AiInsightType::Events => $this->suggestions([
                'event_type_id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'direction' => ['type' => 'string', 'enum' => ['inbound', 'outbound']],
                'suggested_start_at' => ['type' => 'string'],
                'rationale' => ['type' => 'string'],
                'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                'draft' => ['anyOf' => [
                    $this->object(['subject' => ['type' => ['string', 'null']], 'body' => ['type' => 'string']]),
                    ['type' => 'null'],
                ]],
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function suggestions(array $item): array
    {
        return $this->object(['suggestions' => ['type' => 'array', 'items' => $this->object($item)]]);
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
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitize(AiInsightType $type, array $data): array
    {
        return match ($type) {
            AiInsightType::Summary => [
                'summary' => (string) ($data['summary'] ?? ''),
                'highlights' => array_values($data['highlights'] ?? []),
                'risks' => array_values($data['risks'] ?? []),
                'next_steps' => array_values($data['next_steps'] ?? []),
            ],
            AiInsightType::Opportunities => ['suggestions' => $this->sanitizeOpportunities($data['suggestions'] ?? [])],
            AiInsightType::Events => ['suggestions' => $this->sanitizeEvents($data['suggestions'] ?? [])],
        };
    }

    /**
     * @param  list<array<string, mixed>>  $suggestions
     * @return list<array<string, mixed>>
     */
    private function sanitizeOpportunities(array $suggestions): array
    {
        $ids = Product::query()->whereIn('id', array_filter(array_column($suggestions, 'product_id')))->pluck('id')->all();

        return array_map(fn (array $suggestion): array => [
            ...$suggestion,
            'product_id' => in_array($suggestion['product_id'] ?? null, $ids, true) ? $suggestion['product_id'] : null,
        ], array_values($suggestions));
    }

    /**
     * @param  list<array<string, mixed>>  $suggestions
     * @return list<array<string, mixed>>
     */
    private function sanitizeEvents(array $suggestions): array
    {
        $typeIds = EventType::query()->whereIn('id', array_column($suggestions, 'event_type_id'))->pluck('id')->all();
        $valid = [];

        foreach ($suggestions as $suggestion) {
            $startAt = $this->futureDate($suggestion['suggested_start_at'] ?? null);

            if ($startAt === null || ! in_array($suggestion['event_type_id'] ?? null, $typeIds, true)) {
                continue;
            }

            $valid[] = [...$suggestion, 'suggested_start_at' => $startAt->toIso8601String()];
        }

        return $valid;
    }

    private function futureDate(mixed $value): ?Carbon
    {
        try {
            $date = is_string($value) ? Carbon::parse($value)->utc() : null;
        } catch (Throwable) {
            return null;
        }

        return $date?->isFuture() ? $date : null;
    }
}
