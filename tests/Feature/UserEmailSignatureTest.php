<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Http\Resources\UserDetailResource;
use App\Http\Resources\UserResource;
use App\Models\Company;
use App\Models\User;
use App\Services\EmailSignatureTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserEmailSignatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_and_update_save_a_sanitized_signature(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $dirty = '<p><strong>Ada</strong></p><script>alert(1)</script>';

        $created = $this->actingAsApi($actor)
            ->postJson('/api/user', [
                ...$this->userPayload(),
                'email_signature' => $dirty,
            ])
            ->assertCreated()
            ->assertJsonPath('data.email_signature', '<p><strong>Ada</strong></p>');

        $user = User::query()->findOrFail($created->json('data.id'));
        $this->assertSame('<p><strong>Ada</strong></p>', $user->email_signature);

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", [
                'email_signature' => '<p>Hello</p><img src="javascript:alert(1)" alt="x"><img src="/logo.png" alt="rel">',
            ])
            ->assertOk()
            ->assertJsonPath('data.email_signature', '<p>Hello</p><img alt="x" /><img alt="rel" />');

        $stored = $user->fresh()->email_signature;
        $this->assertSame('<p>Hello</p><img alt="x" /><img alt="rel" />', $stored);
        $this->assertStringNotContainsString('javascript:', (string) $stored);
        $this->assertStringNotContainsString('logo.png', (string) $stored);

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", ['email_signature' => ''])
            ->assertOk()
            ->assertJsonPath('data.email_signature', null);

        $this->assertNull($user->fresh()->email_signature);
    }

    public function test_creating_a_user_without_a_signature_stores_the_generic_one(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create([
            'name' => 'Acme',
            'phone' => '555',
            'email' => 'hi@acme.test',
            'image' => 'companies/9/logo.png',
        ]);

        $created = $this->actingAsApi($actor)
            ->postJson('/api/user', [
                ...$this->userPayload(),
                'company_id' => $company->id,
                'email_signature' => null,
            ])
            ->assertCreated();

        $user = User::query()->findOrFail($created->json('data.id'));
        $expected = app(EmailSignatureTemplate::class)->render($user);

        $this->assertNotNull($expected);
        $this->assertSame($expected, $user->email_signature);
        $this->assertSame($expected, $created->json('data.email_signature'));
        $this->assertStringContainsString('Ada Lovelace', $expected);
        $this->assertStringContainsString('src="'.Storage::disk('public')->url('companies/9/logo.png').'"', $expected);

        $omitted = $this->actingAsApi($actor)
            ->postJson('/api/user', [
                ...$this->userPayload(),
                'login' => 'grace',
                'email' => 'grace@example.com',
                'name' => 'Grace Hopper',
            ])
            ->assertCreated();

        $this->assertStringContainsString('Grace Hopper', (string) $omitted->json('data.email_signature'));
    }

    public function test_generic_signature_omits_empty_fields_and_uses_an_absolute_logo(): void
    {
        Storage::fake('public', ['url' => config('filesystems.disks.public.url')]);
        Storage::disk('public')->putFileAs('companies/9', UploadedFile::fake()->image('logo.png', 786, 826), 'logo.png');

        $company = Company::factory()->create([
            'name' => 'Acme',
            'phone' => '555',
            'email' => 'hi@acme.test',
            'image' => 'companies/9/logo.png',
        ]);
        $user = User::factory()->create([
            'name' => 'Ada Lovelace',
            'job_title' => 'Engineer',
            'email' => 'ada@example.com',
            'language' => Language::English,
            'company_id' => $company->id,
        ]);

        $logo = Storage::disk('public')->url('companies/9/logo.png');
        $html = app(EmailSignatureTemplate::class)->render($user);

        $this->assertSame(
            '<p><strong>Ada Lovelace</strong></p>'
            .'<p>Engineer</p>'
            .'<p><a href="mailto:ada&#64;example.com">ada&#64;example.com</a></p>'
            .'<p><strong>Acme</strong></p>'
            .'<p>Phone: 555</p>'
            .'<p><a href="mailto:hi&#64;acme.test">hi&#64;acme.test</a></p>'
            .'<p><img src="'.$logo.'" alt="Acme" width="95" height="100" /></p>',
            $html
        );
        $this->assertMatchesRegularExpression('#src="https?://#', (string) $html);

        $user->company->update(['phone' => '   ', 'email' => null, 'image' => null]);
        $user->update(['job_title' => null]);
        $user->unsetRelation('company');

        $sparse = app(EmailSignatureTemplate::class)->render($user->fresh());

        $this->assertSame(
            '<p><strong>Ada Lovelace</strong></p>'
            .'<p><a href="mailto:ada&#64;example.com">ada&#64;example.com</a></p>'
            .'<p><strong>Acme</strong></p>',
            $sparse
        );
        $this->assertStringNotContainsString('Phone', (string) $sparse);
        $this->assertStringNotContainsString('<img', (string) $sparse);
        $this->assertStringNotContainsString('<p></p>', (string) $sparse);
        $this->assertStringNotContainsString('<br>', (string) $sparse);
    }

    public function test_generic_signature_without_a_company_and_in_spanish(): void
    {
        $alone = User::factory()->create([
            'name' => 'Ada Lovelace',
            'job_title' => null,
            'email' => 'ada@example.com',
            'company_id' => null,
            'language' => Language::English,
        ]);

        $this->assertSame(
            '<p><strong>Ada Lovelace</strong></p><p><a href="mailto:ada&#64;example.com">ada&#64;example.com</a></p>',
            app(EmailSignatureTemplate::class)->render($alone)
        );

        $company = Company::factory()->create([
            'name' => 'Acme',
            'phone' => '555',
            'email' => null,
            'image' => null,
        ]);
        $spanish = User::factory()->create([
            'name' => 'Ada Lovelace',
            'job_title' => null,
            'email' => 'ada.es@example.com',
            'language' => Language::Spanish,
            'company_id' => $company->id,
        ]);

        $this->assertSame(
            '<p><strong>Ada Lovelace</strong></p>'
            .'<p><a href="mailto:ada.es&#64;example.com">ada.es&#64;example.com</a></p>'
            .'<p><strong>Acme</strong></p>'
            .'<p>Teléfono: 555</p>',
            app(EmailSignatureTemplate::class)->render($spanish)
        );
    }

    public function test_default_endpoint_requires_permission_and_does_not_persist(): void
    {
        $user = User::factory()->create([
            'name' => 'Ada Lovelace',
            'job_title' => 'Engineer',
            'email' => 'ada@example.com',
            'language' => Language::English,
            'email_signature' => '<p>Custom</p>',
        ]);

        $this->getJson("/api/user/{$user->id}/email-signature/default")->assertUnauthorized();

        $stranger = User::factory()->create(['role' => 'user']);
        $this->actingAsApi($stranger)
            ->getJson("/api/user/{$user->id}/email-signature/default")
            ->assertForbidden();

        $this->grantPermission($stranger, 'PUT_USER_ID');

        $updatedAt = $user->fresh()->updated_at;

        $this->actingAsApi($stranger)
            ->getJson("/api/user/{$user->id}/email-signature/default")
            ->assertOk()
            ->assertJsonPath(
                'data.email_signature',
                '<p><strong>Ada Lovelace</strong></p><p>Engineer</p><p><a href="mailto:ada&#64;example.com">ada&#64;example.com</a></p>'
            );

        $fresh = $user->fresh();
        $this->assertSame('<p>Custom</p>', $fresh->email_signature);
        $this->assertTrue($fresh->updated_at->eq($updatedAt));
    }

    public function test_a_user_reads_their_own_default_signature_without_permission(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'name' => 'Ada Lovelace',
            'job_title' => 'Engineer',
            'email' => 'ada@example.com',
            'language' => Language::English,
        ]);

        $this->actingAsApi($user)
            ->getJson("/api/user/{$user->id}/email-signature/default")
            ->assertOk()
            ->assertJsonPath(
                'data.email_signature',
                '<p><strong>Ada Lovelace</strong></p><p>Engineer</p><p><a href="mailto:ada&#64;example.com">ada&#64;example.com</a></p>'
            );
    }

    public function test_user_resources_keep_exposing_email_signature(): void
    {
        $user = User::factory()->create(['email_signature' => '<p>Ada</p>']);
        $request = Request::create('/');

        $this->assertSame('<p>Ada</p>', (new UserDetailResource($user))->toArray($request)['email_signature']);
        $this->assertSame('<p>Ada</p>', (new UserResource($user))->toArray($request)['email_signature']);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(): array
    {
        return [
            'name' => 'Ada Lovelace',
            'login' => 'ada',
            'role' => 'user',
            'email' => 'ada@example.com',
            'password' => 'secret12',
            'job_title' => 'Engineer',
            'language' => 'English',
        ];
    }

    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
