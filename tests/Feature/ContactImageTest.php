<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContactImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_it_stores_a_profile_image(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create();
        $path = $this->imagePath($contact, 'jpg');

        $this->actingAsApi($actor)
            ->post("/api/contact/{$contact->id}/image", [
                'image' => UploadedFile::fake()->image('avatar.jpg'),
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $contact->id)
            ->assertJsonPath('data.image_profile', $path);

        Storage::disk('public')->assertExists($path);
        $this->assertSame($path, $contact->fresh()->image_profile);
        $this->assertSame($actor->id, $contact->fresh()->updated_by);
    }

    public function test_it_replaces_and_deletes_the_previous_image(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create();
        $oldPath = $this->imagePath($contact, 'jpg');
        $newPath = $this->imagePath($contact, 'png');

        $this->actingAsApi($actor)
            ->post("/api/contact/{$contact->id}/image", [
                'image' => UploadedFile::fake()->image('avatar.jpg'),
            ])
            ->assertOk();

        Storage::disk('public')->assertExists($oldPath);

        $this->actingAsApi($actor)
            ->post("/api/contact/{$contact->id}/image", [
                'image' => UploadedFile::fake()->image('avatar.png'),
            ])
            ->assertOk()
            ->assertJsonPath('data.image_profile', $newPath);

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_it_rejects_non_image_files(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create();

        $this->actingAsApi($actor)
            ->post("/api/contact/{$contact->id}/image", [
                'image' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    }

    public function test_it_rejects_images_larger_than_two_megabytes(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create();

        $this->actingAsApi($actor)
            ->post("/api/contact/{$contact->id}/image", [
                'image' => UploadedFile::fake()->image('big.jpg')->size(2049),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    }

    public function test_it_deletes_the_profile_image(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create();
        $path = $this->imagePath($contact, 'jpg');

        $this->actingAsApi($actor)
            ->post("/api/contact/{$contact->id}/image", [
                'image' => UploadedFile::fake()->image('avatar.jpg'),
            ])
            ->assertOk();

        $this->actingAsApi($actor)
            ->deleteJson("/api/contact/{$contact->id}/image")
            ->assertOk()
            ->assertJsonPath('data.image_profile', null);

        Storage::disk('public')->assertMissing($path);
        $this->assertNull($contact->fresh()->image_profile);
    }

    public function test_destroy_deletes_the_stored_image(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create();
        $path = $this->imagePath($contact, 'jpg');

        $this->actingAsApi($actor)
            ->post("/api/contact/{$contact->id}/image", [
                'image' => UploadedFile::fake()->image('avatar.jpg'),
            ])
            ->assertOk();

        $this->actingAsApi($actor)
            ->deleteJson("/api/contact/{$contact->id}", ['reason' => 'Duplicated record'])
            ->assertOk();

        Storage::disk('public')->assertMissing($path);
        $this->assertSoftDeleted($contact);
    }

    private function imagePath(Contact $contact, string $extension): string
    {
        return sprintf('contacts/%d/%s_image.%s', $contact->id, now()->format('Y-m-d'), $extension);
    }

    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken)
            ->withHeader('Accept', 'application/json');
    }
}
