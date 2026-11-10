<?php

namespace App\Console\Commands;

use App\Enums\RagSourceType;
use App\Models\ContactLog;
use App\Models\ContactLogAttachment;
use App\Models\Event;
use App\Models\RagChunk;
use App\Services\Llm\LlmException;
use App\Services\Rag\RagIndexer;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Sleep;

class RagIndexCommand extends Command
{
    protected $signature = 'rag:index {--fresh : Delete every chunk first, e.g. after changing the embeddings model}';

    protected $description = 'Index the existing notes, events and PDF attachments for the assistant search';

    /** Records whose chunks share one embeddings request. */
    private const GROUP = 25;

    private const RATE_LIMIT_ATTEMPTS = 5;

    public function handle(RagIndexer $indexer): int
    {
        if ($this->option('fresh')) {
            RagChunk::query()->delete();
        }

        $sources = [
            RagSourceType::ContactLog->value => ContactLog::query()->orderBy('id')->pluck('id'),
            RagSourceType::Event->value => Event::query()->orderBy('id')->pluck('id'),
            RagSourceType::Attachment->value => ContactLogAttachment::query()->whereLike('path', '%.pdf')->orderBy('id')->pluck('id'),
        ];

        try {
            foreach ($sources as $type => $ids) {
                $this->info("Indexing {$ids->count()} {$type} records");
                $this->withProgressBar($ids->chunk(self::GROUP), fn (Collection $group) => $this->sync(
                    $indexer,
                    $group->map(fn (int $id): array => [RagSourceType::from($type), $id])->values()->all()
                ));
                $this->newLine();
            }
        } catch (LlmException $exception) {
            $this->newLine();
            // Indexed records are skipped on the next run, so it continues where this one stopped.
            $this->error("{$exception->getMessage()} Run the command again to continue; see the log for details.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Free tiers limit the texts embedded per minute (Gemini: 100), so a rate limit waits for the next minute.
     *
     * @param  list<array{0: RagSourceType, 1: int}>  $group
     */
    private function sync(RagIndexer $indexer, array $group): void
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $indexer->syncMany($group);

                return;
            } catch (LlmException $exception) {
                if ($exception->getCode() !== 429 || $attempt === self::RATE_LIMIT_ATTEMPTS) {
                    throw $exception;
                }

                $this->newLine();
                $this->warn('Rate limited by the embeddings API; waiting a minute.');
                Sleep::for(1)->minute();
            }
        }
    }
}
