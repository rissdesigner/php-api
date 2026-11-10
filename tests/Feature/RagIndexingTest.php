<?php

namespace Tests\Feature;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use App\Enums\RagSourceType;
use App\Models\Contact;
use App\Models\EventType;
use App\Models\RagChunk;
use App\Models\User;
use App\Services\ContactLogService;
use App\Services\Llm\LlmException;
use App\Services\Rag\RagIndexer;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Feature\Concerns\BuildsRagRecords;
use Tests\TestCase;

class RagIndexingTest extends TestCase
{
    use BuildsRagRecords, RefreshDatabase;

    private User $author;

    private Contact $contact;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeRagIndex();
        $this->author = User::factory()->create(['role' => 'user', 'name' => 'Ana López']);
        $this->contact = Contact::factory()->create(['user_id' => $this->author->id, 'name' => 'Acme Corp']);
    }

    public function test_a_note_is_indexed_with_a_header_and_follows_its_text(): void
    {
        $log = $this->note($this->contact, $this->author, 'Pricing call', '<p>They think our price is <b>too high</b>.</p>');

        $chunk = RagChunk::query()->sole();
        $this->assertSame([RagSourceType::ContactLog, $log->id, $this->contact->id, 'fake-embedding'], [
            $chunk->source_type, $chunk->source_id, $chunk->contact_id, $chunk->embedding_model,
        ]);
        $this->assertSame(
            'Acme Corp · Note · '.now()->toDateString()." · by Ana López\nPricing call They think our price is too high.",
            $chunk->content
        );

        $log->update(['priority' => LogPriority::High, 'type' => LogVisibility::Private]);
        app(RagIndexer::class)->sync(RagSourceType::ContactLog, $log->id);
        $this->assertCount(1, $this->embeddings->calls);

        $log->update(['description' => 'They accepted the price.']);
        $this->assertCount(2, $this->embeddings->calls);
        $this->assertStringContainsString('They accepted the price.', RagChunk::query()->sole()->content);

        $log->delete();
        $this->assertDatabaseCount('rag_chunks', 0);
    }

    public function test_long_text_is_split_into_chunks_that_overlap(): void
    {
        config(['rag.chunk.size' => 100, 'rag.chunk.overlap' => 40]);

        $this->note($this->contact, $this->author, 'Long meeting', implode(' ', [
            'First sentence about pricing.', 'Second sentence about delivery dates.', 'Third sentence about the contract.',
            'Fourth sentence about support hours.', 'Fifth sentence about training.',
        ]));

        $bodies = RagChunk::query()->orderBy('chunk_index')->pluck('content')
            ->map(fn (string $content): string => Str::after($content, "\n"));
        $this->assertSame([
            'Long meeting First sentence about pricing. Second sentence about delivery dates.',
            'Second sentence about delivery dates. Third sentence about the contract.',
            'Third sentence about the contract. Fourth sentence about support hours.',
            'Fourth sentence about support hours. Fifth sentence about training.',
        ], $bodies->all());
    }

    public function test_events_are_indexed_with_their_type_and_notes_but_not_on_timer_updates(): void
    {
        $event = $this->event($this->contact, $this->author, 'Follow-up meeting', 'Worried about the implementation time.');
        $type = EventType::query()->where('code', 'call')->value('name');

        $chunk = RagChunk::query()->sole();
        $this->assertSame([RagSourceType::Event, $event->id], [$chunk->source_type, $chunk->source_id]);
        $this->assertStringStartsWith("Acme Corp · Event: {$type} (outbound) · ", $chunk->content);
        $this->assertStringContainsString('Notes: Worried about the implementation time.', $chunk->content);

        $event->update(['duration_seconds' => 120]);
        $this->assertCount(1, $this->embeddings->calls);
    }

    public function test_pdf_attachments_are_indexed_by_page_and_other_files_are_ignored(): void
    {
        Storage::fake('public');
        $log = $this->note($this->contact, $this->author, 'Proposal sent', 'Attached the proposal.');
        $pdf = $this->proposalPdf($log);
        app(ContactLogService::class)->storeAttachment($log, UploadedFile::fake()->createWithContent('notes.txt', 'Plain text'));

        $chunks = RagChunk::query()->where('source_type', RagSourceType::Attachment)->orderBy('page')->get();
        $this->assertSame([1, 2], $chunks->pluck('page')->all());
        $this->assertSame([$pdf->id, 'Propuesta Acme.pdf'], [$chunks[0]->source_id, $chunks[0]->title]);
        $this->assertStringContainsString('Document: Propuesta Acme.pdf, page 2', $chunks[1]->content);
        $this->assertStringContainsString('five percent discount when delivery is late', $chunks[1]->content);

        app(ContactLogService::class)->destroyAttachment($pdf);
        $this->assertSame(0, RagChunk::query()->where('source_type', RagSourceType::Attachment)->count());
    }

    public function test_an_unreadable_pdf_keeps_the_chunks_already_indexed(): void
    {
        Storage::fake('public');
        $log = $this->note($this->contact, $this->author, 'Proposal sent', 'Attached the proposal.');
        $pdf = $this->proposalPdf($log);
        $indexed = RagChunk::query()->where('source_type', RagSourceType::Attachment)->count();
        $this->assertGreaterThan(0, $indexed);

        Storage::disk('public')->put($pdf->path, 'not a pdf');

        try {
            app(RagIndexer::class)->sync(RagSourceType::Attachment, $pdf->id);
            $this->fail('A PDF the parser cannot read should fail the sync.');
        } catch (Exception $exception) {
            $this->assertNotInstanceOf(RuntimeException::class, $exception);
        }

        $this->assertSame($indexed, RagChunk::query()->where('source_type', RagSourceType::Attachment)->count());

        Storage::disk('public')->delete($pdf->path);

        try {
            app(RagIndexer::class)->sync(RagSourceType::Attachment, $pdf->id);
            $this->fail('A missing PDF should fail the sync.');
        } catch (RuntimeException $exception) {
            $this->assertSame("The PDF [{$pdf->path}] could not be read.", $exception->getMessage());
        }

        $this->assertSame($indexed, RagChunk::query()->where('source_type', RagSourceType::Attachment)->count());
    }

    public function test_renaming_the_contact_reindexes_its_records(): void
    {
        $this->note($this->contact, $this->author, 'Pricing call', 'Too expensive.');

        $this->contact->update(['name' => 'Acme Industries']);

        $this->assertStringStartsWith('Acme Industries · Note', RagChunk::query()->sole()->content);
    }

    public function test_the_index_command_backfills_and_fresh_rebuilds(): void
    {
        config(['rag.auto_index' => false]);
        $this->note($this->contact, $this->author, 'Old note', 'Written before the index existed.');
        $this->assertDatabaseCount('rag_chunks', 0);

        $this->artisan('rag:index')->assertSuccessful();
        $this->artisan('rag:index')->assertSuccessful();
        $this->assertDatabaseCount('rag_chunks', 1);
        $this->assertCount(1, $this->embeddings->calls);

        $this->artisan('rag:index', ['--fresh' => true])->assertSuccessful();
        $this->assertDatabaseCount('rag_chunks', 1);
        $this->assertCount(2, $this->embeddings->calls);
    }

    public function test_the_index_command_waits_out_rate_limits_and_stops_on_other_errors(): void
    {
        Sleep::fake();
        config(['rag.auto_index' => false]);
        $this->note($this->contact, $this->author, 'Old note', 'Written before the index existed.');

        $this->embeddings->exceptions = [new LlmException('Rate limited', 429)];
        $this->artisan('rag:index')->assertSuccessful();
        Sleep::assertSleptTimes(1);
        $this->assertDatabaseCount('rag_chunks', 1);

        $this->embeddings->exceptions = [new LlmException('Bad request', 400)];
        $this->artisan('rag:index', ['--fresh' => true])->assertFailed();
        $this->assertDatabaseCount('rag_chunks', 0);
    }
}
