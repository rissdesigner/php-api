<?php

namespace App\Services\Rag;

use App\Enums\RagSourceType;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\ContactLogAttachment;
use App\Models\Event;
use App\Models\RagChunk;
use App\Models\User;
use App\Services\Llm\EmbeddingClient;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Keeps rag_chunks in step with one note, event or PDF attachment. Every chunk starts with a header
 * (contact, kind, date, author) so a question about "Acme" also matches Acme's records by name.
 */
class RagIndexer
{
    public function __construct(
        private EmbeddingClient $embeddings,
        private PdfText $pdf,
    ) {}

    /**
     * Calls the embeddings API only when the text changed. A missing or deleted source loses its chunks.
     */
    public function sync(RagSourceType $type, int $id): void
    {
        $this->syncMany([[$type, $id]]);
    }

    /**
     * Embeds the changed chunks of every source together, so a backfill makes one request per batch of chunks
     * instead of one per record: free tiers limit the requests per minute.
     *
     * @param  list<array{0: RagSourceType, 1: int}>  $sources
     */
    public function syncMany(array $sources): void
    {
        $model = $this->embeddings->model();
        $changed = [];

        foreach ($sources as [$type, $id]) {
            $chunks = $this->chunksOf($type, $id);
            $hashes = array_map(fn (array $chunk): string => hash('sha256', $model."\n".$chunk['content']), $chunks);
            $stored = RagChunk::query()->where('source_type', $type)->where('source_id', $id)->orderBy('chunk_index');

            if ($stored->pluck('content_hash')->all() !== $hashes) {
                $changed[] = ['type' => $type, 'id' => $id, 'chunks' => $chunks, 'hashes' => $hashes];
            }
        }

        $texts = array_merge(...array_map(fn (array $source): array => array_column($source['chunks'], 'content'), $changed));
        $vectors = $texts === [] ? [] : $this->embeddings->embed($texts);

        DB::transaction(function () use ($changed, $vectors, $model): void {
            foreach ($changed as $source) {
                $this->replace($source, array_splice($vectors, 0, count($source['chunks'])), $model);
            }
        });
    }

    /**
     * @param  array{type: RagSourceType, id: int, chunks: list<array<string, mixed>>, hashes: list<string>}  $source
     * @param  list<list<float>>  $vectors
     */
    private function replace(array $source, array $vectors, string $model): void
    {
        RagChunk::query()->where('source_type', $source['type'])->where('source_id', $source['id'])->delete();

        foreach ($source['chunks'] as $index => $chunk) {
            RagChunk::query()->create([
                ...$chunk,
                'source_type' => $source['type'],
                'source_id' => $source['id'],
                'chunk_index' => $index,
                'content_hash' => $source['hashes'][$index],
                'embedding_model' => $model,
                'embedding' => json_encode($vectors[$index]),
            ]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chunksOf(RagSourceType $type, int $id): array
    {
        return match ($type) {
            RagSourceType::ContactLog => $this->noteChunks($id),
            RagSourceType::Event => $this->eventChunks($id),
            RagSourceType::Attachment => $this->attachmentChunks($id),
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function noteChunks(int $id): array
    {
        $log = ContactLog::query()->with(['contact', 'createdBy'])->find($id);

        if ($log === null) {
            return [];
        }

        $text = implode("\n", array_filter([
            $log->name,
            $this->clean($log->description),
            $this->labeled('Comment', $log->comment),
        ]));

        return $this->chunks($this->header($log->contact, 'Note', $log->created_at, $log->createdBy), $text, [
            'contact_id' => $log->contact_id,
            'title' => $log->name,
            'source_date' => $log->created_at,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eventChunks(int $id): array
    {
        $event = Event::query()->with(['contact', 'eventType', 'user', 'createdBy'])->find($id);

        if ($event === null) {
            return [];
        }

        $kind = 'Event: '.($event->eventType?->name ?? 'Other').($event->direction ? " ({$event->direction->value})" : '');
        $text = implode("\n", array_filter([
            $event->name,
            $this->clean($event->description),
            $this->labeled('Notes', $event->notes),
            $this->labeled('Outcome', $event->outcome?->value),
        ]));

        return $this->chunks($this->header($event->contact, $kind, $event->start_at, $event->user ?? $event->createdBy), $text, [
            'contact_id' => $event->contact_id,
            'title' => $event->name,
            'source_date' => $event->start_at,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function attachmentChunks(int $id): array
    {
        $attachment = ContactLogAttachment::query()->with(['contactLog.contact', 'contactLog.createdBy'])->find($id);
        $log = $attachment?->contactLog;

        if ($log === null || $attachment->path === null || strtolower(pathinfo($attachment->path, PATHINFO_EXTENSION)) !== 'pdf') {
            return [];
        }

        $content = Storage::disk('public')->get($attachment->path);

        // A missing file is not an empty document: treating it as one would drop text already indexed.
        if ($content === null) {
            throw new RuntimeException("The PDF [{$attachment->path}] could not be read.");
        }

        $chunks = [];

        foreach ($this->pdf->pages($content) as $page => $text) {
            $kind = "Document: {$attachment->original_name}, page {$page}";

            array_push($chunks, ...$this->chunks($this->header($log->contact, $kind, $attachment->created_at, $log->createdBy), $text, [
                'contact_id' => $log->contact_id,
                'title' => $attachment->original_name,
                'page' => $page,
                'source_date' => $attachment->created_at,
            ]));
        }

        return $chunks;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<array<string, mixed>>
     */
    private function chunks(string $header, string $text, array $attributes): array
    {
        return array_map(fn (string $piece): array => [
            'page' => null,
            ...$attributes,
            'title' => Str::limit((string) $attributes['title'], 250),
            'content' => $header."\n".$piece,
        ], $this->split($text));
    }

    private function header(?Contact $contact, string $kind, ?CarbonInterface $date, ?User $author): string
    {
        return implode(' · ', array_filter([
            $contact?->name ?? 'No contact',
            $kind,
            $date?->toDateString(),
            $author === null ? null : "by {$author->name}",
        ]));
    }

    /**
     * Groups sentences into chunks of up to chunk.size characters. Each chunk repeats the last sentences of the
     * previous one, up to chunk.overlap characters, so an idea cut in two keeps its context.
     *
     * @return list<string>
     */
    private function split(string $text): array
    {
        $size = (int) config('rag.chunk.size');
        $chunks = [];
        $current = [];

        foreach ($this->sentences($text, $size) as $sentence) {
            if ($current !== [] && mb_strlen(implode(' ', [...$current, $sentence])) > $size) {
                $chunks[] = implode(' ', $current);
                $current = $this->tail($current, (int) config('rag.chunk.overlap'));

                if (mb_strlen(implode(' ', [...$current, $sentence])) > $size) {
                    $current = [];
                }
            }

            $current[] = $sentence;
        }

        if ($current !== []) {
            $chunks[] = implode(' ', $current);
        }

        return $chunks;
    }

    /**
     * Sentences and lines of the text, with any of them longer than $size cut into $size pieces.
     *
     * @return list<string>
     */
    private function sentences(string $text, int $size): array
    {
        return collect(preg_split('/(?<=[.!?])\s+|\n+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->map(fn (string $sentence): string => trim($sentence))
            ->reject(fn (string $sentence): bool => $sentence === '')
            ->flatMap(fn (string $sentence): array => mb_str_split($sentence, $size))
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $sentences
     * @return list<string>
     */
    private function tail(array $sentences, int $length): array
    {
        $tail = [];

        foreach (array_reverse($sentences) as $sentence) {
            if (mb_strlen(implode(' ', [$sentence, ...$tail])) > $length) {
                break;
            }

            array_unshift($tail, $sentence);
        }

        return $tail;
    }

    /**
     * Rich text loses its tags but keeps its line breaks, which split() uses as boundaries.
     */
    private function clean(?string $value): string
    {
        $text = preg_replace('#<br\s*/?>|</p>|</li>|</div>#i', "\n", (string) $value) ?? '';
        $text = html_entity_decode(strip_tags($text));

        return trim((string) preg_replace(['/[ \t]+/', "/\n\s*\n+/"], [' ', "\n\n"], $text));
    }

    private function labeled(string $label, ?string $value): ?string
    {
        $value = $this->clean($value);

        return $value === '' ? null : "{$label}: {$value}";
    }
}
