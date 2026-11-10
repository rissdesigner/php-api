<?php

namespace App\Services\Assistant;

use App\Enums\AssistantTool;
use App\Enums\RagSourceType;
use App\Models\Contact;
use App\Models\ContactLogAttachment;
use App\Models\RagChunk;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\Rag\RagSearch;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Runs the steps planned by AssistantRouter and turns their results into numbered context for the answer.
 */
class AssistantTools
{
    public function __construct(
        private RagSearch $search,
        private DashboardService $dashboard,
    ) {}

    /**
     * Metrics follow the dashboard permission and scope: admins see the whole team, sellers their own sales.
     *
     * @return list<AssistantTool>
     */
    public function available(User $actor): array
    {
        return $actor->hasPermission('DASHBOARD_VIEW')
            ? AssistantTool::cases()
            : [AssistantTool::SearchRecords];
    }

    /**
     * Every source and data row gets a reference number, unique across the steps, that the answer cites.
     *
     * @param  list<array<string, mixed>>  $steps
     * @return array{context: list<string>, citations: array<int, array<string, mixed>>, missing_contact: ?string}
     */
    public function run(array $steps, User $actor, ?Contact $contact): array
    {
        $context = [];
        $citations = [];
        $missingContact = null;

        foreach ($steps as $step) {
            $block = match ($step['tool']) {
                AssistantTool::SearchRecords => $this->searchRecords($step, $actor, $contact, count($citations)),
                AssistantTool::TopCustomers => $this->topCustomers($step, $actor, count($citations)),
                AssistantTool::OverdueCustomers => $this->overdueCustomers($step, $actor, count($citations)),
            };

            if (isset($block['missing_contact'])) {
                $missingContact ??= $block['missing_contact'];

                continue;
            }

            if ($block !== null) {
                $context[] = $block['text'];
                $citations += $block['citations'];
            }
        }

        return ['context' => $context, 'citations' => $citations, 'missing_contact' => $missingContact];
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array{text: string, citations: array<int, array<string, mixed>>}|array{missing_contact: string}|null
     */
    private function searchRecords(array $step, User $actor, ?Contact $contact, int $offset): ?array
    {
        $contactIds = $this->contactIds($step, $actor, $contact);

        // An empty list matched nobody, so there is nothing to embed or cite.
        if ($contactIds === []) {
            return ['missing_contact' => $step['contact_name']];
        }

        $chunks = $this->search->search($step['query'], $actor, $contactIds, (int) config('rag.search.limit'));

        if ($chunks->isEmpty()) {
            return null;
        }

        $contacts = Contact::query()->whereIn('id', $chunks->pluck('contact_id')->filter()->unique())->pluck('name', 'id');
        $attachments = ContactLogAttachment::query()
            ->whereIn('id', $chunks->where('source_type', RagSourceType::Attachment)->pluck('source_id'))
            ->get()
            ->keyBy('id');
        $sources = [];
        $citations = [];

        foreach ($chunks->values() as $index => $chunk) {
            $ref = $offset + $index + 1;
            $contactName = $contacts->get($chunk->contact_id);
            $sources[] = $this->tag('source', [
                'ref' => $ref, 'type' => $chunk->source_type->value, 'contact' => $contactName,
                'date' => $chunk->source_date?->toDateString(), 'title' => $chunk->title, 'page' => $chunk->page,
            ], $chunk->content);
            $citations[$ref] = $this->chunkCitation($ref, $chunk, $contactName, $attachments);
        }

        return ['text' => implode("\n\n", $sources), 'citations' => $citations];
    }

    /**
     * The contact the conversation was opened from, or the visible contacts whose name matches.
     * Null searches every visible contact. An empty list means the named contact is not among them.
     *
     * @param  array<string, mixed>  $step
     * @return list<int>|null
     */
    private function contactIds(array $step, User $actor, ?Contact $contact): ?array
    {
        if ($contact !== null) {
            return [$contact->id];
        }

        if ($step['contact_name'] === null) {
            return null;
        }

        return Contact::query()
            ->visibleTo($actor)
            ->whereLikeUnaccent('contacts.name', '%'.addcslashes($step['contact_name'], '%_\\').'%')
            ->limit(20)
            ->pluck('id')
            ->all();
    }

    /**
     * @param  Collection<int, ContactLogAttachment>  $attachments
     * @return array<string, mixed>
     */
    private function chunkCitation(int $ref, RagChunk $chunk, ?string $contactName, Collection $attachments): array
    {
        $attachment = $chunk->source_type === RagSourceType::Attachment ? $attachments->get($chunk->source_id) : null;

        return $this->citation($ref, $chunk->source_type->value, $chunk->source_id, $chunk->title, $chunk->contact_id, $contactName, [
            'date' => $chunk->source_date?->toDateString(),
            'page' => $chunk->page,
            // The first line is the header added at indexing time.
            'excerpt' => Str::limit(Str::after($chunk->content, "\n"), 300),
            'contact_log_id' => $attachment?->contact_log_id,
            'file_url' => $attachment?->path === null ? null : Storage::disk('public')->url($attachment->path),
        ]);
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array{text: string, citations: array<int, array<string, mixed>>}
     */
    private function topCustomers(array $step, User $actor, int $offset): array
    {
        $from = $step['date_from'] ?? Carbon::create(1970);
        $to = $step['date_to']?->endOfDay() ?? now();
        $period = $step['date_from'] === null && $step['date_to'] === null
            ? 'all history'
            : "{$from->toDateString()} to {$to->toDateString()}";
        $rows = $this->dashboard->topCustomers($from, $to, $this->userId($actor), $step['limit'] ?? 5);

        return $this->table(AssistantTool::TopCustomers, ['period' => $period, 'currency' => 'MXN'], $rows, $offset,
            fn (array $row): string => "{$row['name']}: invoiced {$row['invoiced_amount']}, paid {$row['paid_amount']}");
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array{text: string, citations: array<int, array<string, mixed>>}
     */
    private function overdueCustomers(array $step, User $actor, int $offset): array
    {
        $asOf = now();
        $rows = $this->dashboard->overdueCustomers($asOf, $this->userId($actor), $step['limit'] ?? 20);

        return $this->table(AssistantTool::OverdueCustomers, ['as_of' => $asOf->toDateString(), 'currency' => 'MXN'], $rows, $offset,
            fn (array $row): string => "{$row['name']}: {$row['invoices']} overdue invoices, overdue balance {$row['amount']}, "
                ."oldest due date {$row['oldest_due_date']} ("
                .(int) Carbon::parse($row['oldest_due_date'])->diffInDays($asOf->copy()->startOfDay()).' days overdue)');
    }

    /**
     * Metrics rows as a <data> block with one reference per row, which links to the contact.
     *
     * @param  array<string, string>  $attributes
     * @param  list<array<string, mixed>>  $rows
     * @return array{text: string, citations: array<int, array<string, mixed>>}
     */
    private function table(AssistantTool $tool, array $attributes, array $rows, int $offset, Closure $line): array
    {
        $lines = [];
        $citations = [];

        foreach ($rows as $index => $row) {
            $ref = $offset + $index + 1;
            $lines[] = "[{$ref}] ".$line($row);
            $citations[$ref] = $this->citation($ref, 'contact', $row['contact_id'], $row['name'], $row['contact_id'], $row['name']);
        }

        // An empty result is an answer too, such as "there are no overdue customers", so the block is always sent.
        $body = $lines === [] ? 'No rows.' : implode("\n", $lines);

        return ['text' => $this->tag('data', ['tool' => $tool->value, ...$attributes], $body), 'citations' => $citations];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function citation(int $ref, string $type, int $id, string $title, ?int $contactId, ?string $contactName, array $extra = []): array
    {
        return [
            'ref' => $ref,
            'type' => $type,
            'id' => $id,
            'title' => $title,
            'contact' => $contactId === null ? null : ['id' => $contactId, 'name' => $contactName],
            'date' => null,
            'page' => null,
            'excerpt' => null,
            'contact_log_id' => null,
            'file_url' => null,
            ...$extra,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function tag(string $name, array $attributes, string $body): string
    {
        $attributes = collect($attributes)
            ->reject(fn (mixed $value): bool => $value === null || $value === '')
            ->map(fn (mixed $value, string $key): string => $key.'="'.e((string) $value).'"')
            ->implode(' ');
        // Records are written by users, so a closing tag inside them must not end the block early.
        $body = (string) preg_replace('#</(source|data)#i', '< /$1', $body);

        return "<{$name} {$attributes}>\n{$body}\n</{$name}>";
    }

    private function userId(User $actor): ?int
    {
        return $actor->isAdmin() ? null : $actor->id;
    }
}
