<?php

namespace Tests\Feature;

use App\Enums\LogVisibility;
use App\Enums\RagSourceType;
use App\Models\Contact;
use App\Models\RagChunk;
use App\Models\User;
use App\Services\Rag\RagSearch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsRagRecords;
use Tests\TestCase;

class RagSearchTest extends TestCase
{
    use BuildsRagRecords, RefreshDatabase;

    private User $admin;

    private User $seller;

    private User $otherSeller;

    private Contact $acme;

    private Contact $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeRagIndex();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->seller = User::factory()->create(['role' => 'user']);
        $this->otherSeller = User::factory()->create(['role' => 'user']);
        $this->acme = Contact::factory()->create(['user_id' => $this->seller->id, 'name' => 'Acme Corp']);
        $this->beta = Contact::factory()->create(['user_id' => $this->otherSeller->id, 'name' => 'Beta SA']);
    }

    public function test_results_are_ordered_by_similarity_with_their_distance(): void
    {
        $this->note($this->acme, $this->seller, 'Training', 'They asked for training sessions.');
        $this->note($this->acme, $this->seller, 'Pricing objection', 'The price is too high compared with their provider.');

        $results = $this->search('price too high provider', $this->seller);

        $this->assertSame(['Pricing objection', 'Training'], $results->pluck('title')->all());
        $this->assertLessThan($results[1]->distance, $results[0]->distance);
    }

    public function test_private_notes_and_their_pdfs_are_only_found_by_their_author_even_for_admins(): void
    {
        Storage::fake('public');
        $private = $this->note($this->acme, $this->seller, 'Private pricing note', 'Price discussion.', LogVisibility::Private);
        $this->proposalPdf($private);

        $this->assertEqualsCanonicalizing(
            [RagSourceType::Attachment->value, RagSourceType::ContactLog->value],
            $this->search('penalty discount delivery late price discussion', $this->seller)->pluck('source_type.value')->unique()->all()
        );
        $this->assertCount(0, $this->search('penalty discount delivery late price discussion', $this->admin));
    }

    public function test_sellers_only_find_records_of_their_contacts_and_their_events(): void
    {
        $this->note($this->beta, $this->otherSeller, 'Beta price note', 'Price discussion.');
        $this->event($this->acme, $this->otherSeller, 'Price call by someone else', 'Price discussion.');
        $this->note($this->acme, $this->otherSeller, 'Public note on my contact', 'Price discussion.');

        $this->assertSame(['Public note on my contact'], $this->search('price discussion', $this->seller)->pluck('title')->all());
        $this->assertCount(3, $this->search('price discussion', $this->admin));
    }

    public function test_permission_changes_apply_without_reindexing(): void
    {
        $log = $this->note($this->acme, $this->otherSeller, 'Shared note', 'Price discussion.');
        $this->assertCount(1, $this->search('price discussion', $this->seller));

        $log->update(['type' => LogVisibility::Private]);
        $this->assertCount(0, $this->search('price discussion', $this->seller));

        $log->update(['type' => LogVisibility::Public]);
        $this->acme->update(['user_id' => $this->otherSeller->id]);
        $this->assertCount(0, $this->search('price discussion', $this->seller));

        $this->acme->delete();
        $this->assertCount(0, $this->search('price discussion', $this->admin));

        // One call indexed the note; the other four embedded the search queries.
        $this->assertCount(5, $this->embeddings->calls);
        $this->assertDatabaseCount('rag_chunks', 1);
    }

    public function test_search_can_be_limited_to_some_contacts(): void
    {
        $this->note($this->acme, $this->seller, 'Acme price', 'Price discussion.');
        $this->note($this->beta, $this->otherSeller, 'Beta price', 'Price discussion.');

        $this->assertSame([$this->beta->id], $this->search('price discussion', $this->admin, [$this->beta->id])->pluck('contact_id')->all());
    }

    public function test_chunks_of_another_embeddings_model_are_ignored(): void
    {
        $this->note($this->acme, $this->seller, 'Pricing', 'Price discussion.');
        RagChunk::query()->update(['embedding_model' => 'old-model']);

        $this->assertCount(0, $this->search('price discussion', $this->seller));
    }

    /**
     * @param  list<int>|null  $contactIds
     * @return Collection<int, RagChunk>
     */
    private function search(string $query, User $user, ?array $contactIds = null): Collection
    {
        return app(RagSearch::class)->search($query, $user, $contactIds, 8);
    }
}
