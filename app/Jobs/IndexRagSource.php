<?php

namespace App\Jobs;

use App\Enums\RagSourceType;
use App\Services\Rag\RagIndexer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IndexRagSource implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(
        public RagSourceType $type,
        public int $id,
    ) {
        $this->afterCommit();
    }

    public function handle(RagIndexer $indexer): void
    {
        $indexer->sync($this->type, $this->id);
    }
}
