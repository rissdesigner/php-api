<?php

namespace Tests\Feature\Concerns;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\ContactLogAttachment;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Status;
use App\Models\User;
use App\Services\ContactLogService;
use App\Services\Llm\EmbeddingClient;
use Illuminate\Http\UploadedFile;
use Tests\Fakes\FakeEmbeddingClient;

/**
 * Notes, events and attachments indexed on save with the fake embeddings, as RAG_AUTO_INDEX does outside tests.
 */
trait BuildsRagRecords
{
    protected FakeEmbeddingClient $embeddings;

    protected function fakeRagIndex(): void
    {
        config(['rag.auto_index' => true, 'rag.search.min_similarity' => 0.05]);
        $this->embeddings = new FakeEmbeddingClient;
        $this->app->instance(EmbeddingClient::class, $this->embeddings);
    }

    protected function note(
        Contact $contact,
        User $author,
        string $name,
        ?string $description,
        LogVisibility $visibility = LogVisibility::Public,
    ): ContactLog {
        return ContactLog::query()->create([
            'contact_id' => $contact->id,
            'name' => $name,
            'description' => $description,
            'type' => $visibility,
            'priority' => LogPriority::Medium,
            'created_by' => $author->id,
            'updated_by' => $author->id,
        ]);
    }

    protected function event(Contact $contact, User $owner, string $name, string $notes): Event
    {
        return Event::query()->create([
            'slug' => 'EV-'.fake()->unique()->numerify('#####'),
            'contact_id' => $contact->id,
            'name' => $name,
            'event_type_id' => EventType::query()->where('code', 'call')->value('id'),
            'status_id' => Status::query()->where('code', 'EV_COMPLETED')->value('id'),
            'direction' => 'outbound',
            'start_at' => now()->subDay(),
            'notes' => $notes,
            'user_id' => $owner->id,
            'created_by' => $owner->id,
        ]);
    }

    /**
     * Two pages: the proposal for Acme Corp and its penalty clause. Needs Storage::fake('public').
     */
    protected function proposalPdf(ContactLog $log): ContactLogAttachment
    {
        return app(ContactLogService::class)->storeAttachment($log, UploadedFile::fake()->createWithContent(
            'Propuesta Acme.pdf',
            (string) file_get_contents(base_path('tests/Fixtures/proposal.pdf'))
        ));
    }
}
