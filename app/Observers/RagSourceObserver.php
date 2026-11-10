<?php

namespace App\Observers;

use App\Enums\RagSourceType;
use App\Jobs\IndexRagSource;
use App\Models\Contact;
use App\Models\ContactLogAttachment;
use Illuminate\Database\Eloquent\Model;

/**
 * Queues the reindex of notes, events and attachments whose indexed text changed.
 * Contacts are observed too because their name is part of the header of every chunk.
 */
class RagSourceObserver
{
    public function saved(Model $model): void
    {
        if (! config('rag.auto_index')) {
            return;
        }

        if ($model instanceof Contact) {
            if ($model->wasChanged('name')) {
                $this->reindexContact($model);
            }

            return;
        }

        $type = RagSourceType::fromModel($model);

        if ($model->wasRecentlyCreated || $model->wasChanged($type->indexedFields())) {
            IndexRagSource::dispatch($type, $model->getKey());
        }
    }

    public function deleted(Model $model): void
    {
        $this->resync($model);
    }

    public function restored(Model $model): void
    {
        $this->resync($model);
    }

    private function resync(Model $model): void
    {
        // Chunks of a deleted contact are already hidden by search, which only looks at visible contacts.
        if (config('rag.auto_index') && ! $model instanceof Contact) {
            IndexRagSource::dispatch(RagSourceType::fromModel($model), $model->getKey());
        }
    }

    private function reindexContact(Contact $contact): void
    {
        $logIds = $contact->logs()->pluck('id');

        $logIds->each(fn (int $id) => IndexRagSource::dispatch(RagSourceType::ContactLog, $id));
        $contact->events()->pluck('id')->each(fn (int $id) => IndexRagSource::dispatch(RagSourceType::Event, $id));
        ContactLogAttachment::query()->whereIn('contact_log_id', $logIds)->pluck('id')
            ->each(fn (int $id) => IndexRagSource::dispatch(RagSourceType::Attachment, $id));
    }
}
