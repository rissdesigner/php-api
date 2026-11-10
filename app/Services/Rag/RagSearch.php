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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Permissions come from the model scopes on every query instead of being copied into the index, so a note made
 * private or a contact reassigned stops showing up at once, without reindexing.
 */
class RagSearch
{
    public function __construct(private EmbeddingClient $embeddings) {}

    /**
     * Chunks most similar to $query among the records the actor can see, closest first.
     *
     * @param  list<int>|null  $contactIds  Restricts the search to these contacts.
     * @return Collection<int, RagChunk>
     */
    public function search(string $query, User $actor, ?array $contactIds, int $limit): Collection
    {
        $vector = $this->embeddings->embed([$query])[0];
        $maxDistance = 1 - (float) config('rag.search.min_similarity');

        return DB::transaction(function () use ($vector, $maxDistance, $actor, $contactIds, $limit): Collection {
            // HNSW filters after picking its candidates; iterative scan keeps looking until the filters leave $limit rows.
            DB::statement("SET LOCAL hnsw.iterative_scan = 'relaxed_order'");

            return RagChunk::query()
                ->select(['id', 'source_type', 'source_id', 'contact_id', 'title', 'page', 'content', 'source_date'])
                ->selectVectorDistance('embedding', $vector, 'distance')
                ->where('embedding_model', $this->embeddings->model())
                ->when($contactIds !== null, fn (Builder $chunks) => $chunks->whereIn('contact_id', $contactIds))
                ->where(fn (Builder $chunks) => $chunks
                    ->whereNull('contact_id')
                    ->orWhereIn('contact_id', Contact::query()->visibleTo($actor)->select('id')))
                ->where(fn (Builder $chunks) => $this->visibleSources($chunks, $actor))
                ->whereVectorDistanceLessThan('embedding', $vector, $maxDistance)
                ->orderByVectorDistance('embedding', $vector)
                ->limit($limit)
                ->get()
                // relaxed_order may return rows slightly out of order.
                ->sortBy('distance')
                ->values();
        });
    }

    /**
     * @param  Builder<RagChunk>  $chunks
     */
    private function visibleSources(Builder $chunks, User $actor): void
    {
        $notes = fn () => ContactLog::query()->visibleTo($actor)->select('id');

        $chunks
            ->where(fn (Builder $note) => $note
                ->where('source_type', RagSourceType::ContactLog)
                ->whereIn('source_id', $notes()))
            ->orWhere(fn (Builder $event) => $event
                ->where('source_type', RagSourceType::Event)
                ->whereIn('source_id', Event::query()->visibleTo($actor)->select('id')))
            ->orWhere(fn (Builder $attachment) => $attachment
                ->where('source_type', RagSourceType::Attachment)
                ->whereIn('source_id', ContactLogAttachment::query()->whereIn('contact_log_id', $notes())->select('id')));
    }
}
