<?php

namespace Tests\Feature;

use App\Enums\EmailStatus;
use App\Enums\Language;
use App\Jobs\SendOutboundEmail;
use App\Mail\OutboundEmail;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\Currency;
use App\Models\Email;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\SaleLog;
use App\Models\Status;
use App\Models\User;
use App\Services\EmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class EmailsTest extends TestCase
{
    use RefreshDatabase;

    // A 1x1 PNG, as Quill pastes it.
    private const PIXEL_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_sending_requires_authentication_and_permission(): void
    {
        $this->postJson('/api/email', [])->assertUnauthorized();

        $user = User::factory()->create(['role' => 'user']);

        $this->actingAsApi($user)
            ->postJson('/api/email', $this->payload())
            ->assertForbidden();
    }

    public function test_it_queues_the_message_and_sends_from_the_system_address(): void
    {
        Queue::fake();
        $sender = User::factory()->create(['role' => 'admin', 'name' => 'Ada Seller']);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.error');

        Queue::assertPushed(SendOutboundEmail::class);

        Mail::fake();
        $email = Email::query()->firstOrFail();
        (new SendOutboundEmail($email->id))->handle();

        Mail::assertSent(OutboundEmail::class, function (OutboundEmail $mail) use ($sender): bool {
            $mail->assertFrom(config('mail.from.address'), $sender->name);
            $mail->assertHasReplyTo($sender->email, $sender->name);
            $mail->assertHasTo('client@example.com');
            $mail->assertHasBcc('copy@example.com');

            return true;
        });

        $email->refresh();
        $this->assertSame('sent', $email->status->value);
        $this->assertNotNull($email->sent_at);
        $this->assertSame($sender->id, $email->user_id);
        $this->assertSame('client@example.com', $email->to);
        $this->assertSame('copy@example.com', $email->bcc);
        $this->assertStringContainsString('text-align: center', $email->body);
        $this->assertStringNotContainsString('<script', $email->body);
    }

    public function test_a_transport_failure_is_stored_and_hidden_from_the_response(): void
    {
        Mail::shouldReceive('send')->once()->andThrow(new TransportException('535 Authentication failed'));
        $sender = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAsApi($sender)->postJson('/api/email', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonMissingPath('data.error');

        $this->assertStringNotContainsString('535', $response->getContent());
        $this->assertStringContainsString('535', Email::query()->firstOrFail()->error);
    }

    public function test_a_job_the_queue_gives_up_on_marks_a_pending_email_failed(): void
    {
        Queue::fake();
        $sender = User::factory()->create(['role' => 'admin']);
        $this->actingAsApi($sender)->postJson('/api/email', $this->payload())->assertCreated();
        $email = Email::query()->firstOrFail();

        (new SendOutboundEmail($email->id))->failed(new RuntimeException('Job has timed out.'));

        $email->refresh();
        $this->assertSame(EmailStatus::Failed, $email->status);
        $this->assertSame('Job has timed out.', $email->error);

        $email->update(['status' => EmailStatus::Sent, 'error' => null]);
        (new SendOutboundEmail($email->id))->failed(new RuntimeException('Late failure.'));

        $this->assertSame(EmailStatus::Sent, $email->fresh()->status);
    }

    public function test_sending_is_rate_limited_per_user(): void
    {
        Queue::fake();
        $sender = User::factory()->create(['role' => 'admin']);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->actingAsApi($sender)->postJson('/api/email', $this->payload())->assertCreated();
        }

        $this->actingAsApi($sender)->postJson('/api/email', $this->payload())->assertTooManyRequests();

        $other = User::factory()->create(['role' => 'admin']);
        $this->actingAsApi($other)->postJson('/api/email', $this->payload())->assertCreated();
    }

    public function test_it_stores_a_hashed_upload_and_a_generated_file_on_a_document(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['role' => 'admin']);
        Storage::disk('local')->put('documents/quotes/Q-1.pdf', '%PDF');

        $quote = new Quote;
        $quote->id = 42;
        $quote->exists = true;

        $created = $this->actingAsApi($sender)->post('/api/email', [
            ...$this->payload(),
            'attachments' => [UploadedFile::fake()->create('quote.pdf', 12, 'application/pdf')],
        ], ['Accept' => 'application/json']);

        $created->assertCreated()
            ->assertJsonPath('data.attachments.0.original_name', 'quote.pdf')
            ->assertJsonPath('data.attachments.0.created_by_user.id', $sender->id)
            ->assertJsonMissingPath('data.attachments.0.path');

        $path = Email::query()->findOrFail($created->json('data.id'))->attachments()->value('path');
        $this->assertNotSame('quote.pdf', basename($path));
        Storage::disk('local')->assertExists($path);

        $email = app(EmailService::class)->send(
            subject: 'Quote',
            body: '<p>Hello</p>',
            to: ['client@example.com'],
            bcc: [],
            sender: $sender,
            attachments: [[
                'path' => 'documents/quotes/Q-1.pdf',
                'original_name' => 'Q-1.pdf',
                'mime' => 'application/pdf',
            ]],
            document: $quote,
            attachDocumentPdf: false,
        );

        $this->assertSame('quote', $email->getAttributes()['documentable_type']);
        $this->assertSame(42, $email->documentable_id);
        $this->assertSame('Q-1.pdf', $email->attachments[0]->original_name);
        $this->assertNotSame('documents/quotes/Q-1.pdf', $email->attachments[0]->path);
        Storage::disk('local')->assertExists($email->attachments[0]->path);
        Storage::disk('local')->assertExists('documents/quotes/Q-1.pdf');
    }

    public function test_index_filters_and_hides_other_users_mail(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->grantPermission($owner, 'GET_EMAILS', 'POST_EMAIL');
        $this->grantPermission($other, 'GET_EMAILS');

        $created = $this->actingAsApi($owner)
            ->postJson('/api/email', $this->payload(['subject' => 'Visible deal']))
            ->assertCreated();

        $id = $created->json('data.id');

        $this->actingAsApi($owner)
            ->getJson('/api/emails?filter[subject]=Visible&filter[status]=sent')
            ->assertOk()
            ->assertJsonPath('data.0.id', $id);

        $this->actingAsApi($other)
            ->getJson('/api/emails')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAsApi($other)->getJson('/api/email/'.$id)->assertNotFound();

        $this->actingAsApi($admin)
            ->getJson('/api/email/'.$id)
            ->assertOk()
            ->assertJsonPath('data.subject', 'Visible deal')
            ->assertJsonMissingPath('data.error');
    }

    public function test_it_rejects_invalid_recipients_and_oversized_attachments(): void
    {
        $sender = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['to' => ['not-an-email']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to.0');

        // Valid per RFC, but the comma splits it apart when the list is stored and sent.
        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['to' => ['"a,b"@example.com'], 'bcc' => ['ops@[127.0.0.1]']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to.0', 'bcc.0']);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['body' => '<p><br></p><p>&nbsp;</p>']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');

        config(['email.max_recipients' => 2]);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload([
                'to' => ['a@example.com', 'b@example.com'],
                'bcc' => ['c@example.com'],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        config([
            'email.max_attachment_kilobytes' => 10240,
            'email.max_total_kilobytes' => 1,
        ]);

        $this->actingAsApi($sender)->post('/api/email', [
            ...$this->payload(),
            'attachments' => [
                UploadedFile::fake()->create('a.pdf', 1, 'application/pdf'),
                UploadedFile::fake()->create('b.pdf', 1, 'application/pdf'),
            ],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachments');

        $this->actingAsApi($sender)->post('/api/email', [
            ...$this->payload(),
            'attachments' => [UploadedFile::fake()->create('notes.exe', 1, 'application/octet-stream')],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachments.0');
    }

    public function test_sending_without_a_document_is_valid_and_writes_no_log(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.documentable_type', null)
            ->assertJsonPath('data.documentable_id', null);

        $this->assertSame(0, ContactLog::query()->count());
        $this->assertSame(0, SaleLog::query()->count());
    }

    public function test_document_reference_is_rejected_when_incomplete_invalid_or_missing(): void
    {
        $sender = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['documentable_type' => 'task', 'documentable_id' => 1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('documentable_type');

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['documentable_type' => 'contact']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('documentable_id');

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['documentable_id' => 1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('documentable_type');

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['documentable_type' => 'contact', 'documentable_id' => 999999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('documentable_id');

        $this->actingAsApi($sender)
            ->getJson('/api/emails?filter[documentable_type]=task')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.documentable_type');
    }

    public function test_a_document_the_sender_cannot_see_is_not_found(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $sender = User::factory()->create(['role' => 'user']);
        $this->grantPermission($sender, 'POST_EMAIL');
        $contact = Contact::factory()->create(['user_id' => $owner->id, 'created_by' => $owner->id]);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload([
                'documentable_type' => 'contact',
                'documentable_id' => $contact->id,
            ]))
            ->assertNotFound();
    }

    public function test_someone_who_can_see_the_contact_can_open_the_email(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['role' => 'user']);
        $viewer = User::factory()->create(['role' => 'user']);
        $outsider = User::factory()->create(['role' => 'user']);
        $this->grantPermission($sender, 'POST_EMAIL');
        $this->grantPermission($viewer, 'GET_CONTACT_ID');
        $this->grantPermission($outsider, 'GET_CONTACT_ID');
        $contact = Contact::factory()->create([
            'user_id' => $sender->id,
            'created_by' => $viewer->id,
            'email' => 'jane@example.com',
        ]);

        $emailId = $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload([
                'documentable_type' => 'contact',
                'documentable_id' => $contact->id,
                'bcc' => [],
            ]))
            ->assertCreated()
            ->json('data.id');

        $this->actingAsApi($viewer)
            ->getJson('/api/email/'.$emailId)
            ->assertOk()
            ->assertJsonPath('data.documentable_id', $contact->id);

        $this->actingAsApi($outsider)
            ->getJson('/api/email/'.$emailId)
            ->assertNotFound();

        $this->assertTrue(ContactLog::query()
            ->where('contact_id', $contact->id)
            ->where('email_id', $emailId)
            ->exists());
        $this->assertSame(0, SaleLog::query()->count());
    }

    public function test_the_contact_owner_can_open_an_email_sent_from_another_users_event(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['role' => 'user']);
        $contactOwner = User::factory()->create(['role' => 'user']);
        $outsider = User::factory()->create(['role' => 'user']);
        $this->grantPermission($sender, 'POST_EMAIL');
        $this->grantPermission($contactOwner, 'GET_CONTACT_ID');
        $this->grantPermission($outsider, 'GET_CONTACT_ID');
        $contact = Contact::factory()->create([
            'user_id' => $contactOwner->id,
            'created_by' => $contactOwner->id,
            'email' => 'jane@example.com',
        ]);
        $event = Event::query()->create([
            'slug' => 'EV-T-000020',
            'contact_id' => $contact->id,
            'name' => 'Kickoff',
            'event_type_id' => EventType::query()->where('code', 'meeting')->value('id'),
            'status_id' => Status::query()->where('code', 'EV_PENDING')->value('id'),
            'start_at' => now(),
            'user_id' => $sender->id,
            'created_by' => $sender->id,
        ]);

        $emailId = $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload([
                'documentable_type' => 'event',
                'documentable_id' => $event->id,
                'bcc' => [],
            ]))
            ->assertCreated()
            ->json('data.id');

        $this->assertTrue(ContactLog::query()
            ->where('contact_id', $contact->id)
            ->where('email_id', $emailId)
            ->exists());

        $this->actingAsApi($contactOwner)
            ->getJson('/api/email/'.$emailId)
            ->assertOk()
            ->assertJsonPath('data.documentable_type', 'event');

        $this->actingAsApi($outsider)
            ->getJson('/api/email/'.$emailId)
            ->assertNotFound();
    }

    public function test_an_attachment_downloads_only_from_its_own_email(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['role' => 'admin']);

        $first = $this->actingAsApi($sender)->post('/api/email', [
            ...$this->payload(),
            'attachments' => [UploadedFile::fake()->create('quote.pdf', 12, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $second = $this->actingAsApi($sender)->post('/api/email', [
            ...$this->payload(['subject' => 'Other']),
            'attachments' => [UploadedFile::fake()->create('other.pdf', 8, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $attachmentId = $first->json('data.attachments.0.id');
        $foreignId = $second->json('data.attachments.0.id');

        $this->actingAsApi($sender)
            ->get('/api/email/'.$first->json('data.id').'/attachment/'.$attachmentId)
            ->assertOk()
            ->assertDownload('quote.pdf');

        $this->actingAsApi($sender)
            ->get('/api/email/'.$first->json('data.id').'/attachment/'.$foreignId)
            ->assertNotFound();
    }

    public function test_a_generic_draft_uses_the_signature_and_the_contact_email(): void
    {
        $withSignature = User::factory()->create([
            'role' => 'admin',
            'language' => Language::English,
            'email_signature' => '<p><strong>Ada</strong></p>',
        ]);
        $plain = User::factory()->create([
            'role' => 'admin',
            'language' => Language::English,
            'email_signature' => null,
        ]);
        $contact = Contact::factory()->create([
            'user_id' => $withSignature->id,
            'email' => null,
        ]);
        $quote = $this->quoteFor($withSignature);

        $this->actingAsApi($withSignature)
            ->postJson('/api/email/draft')
            ->assertOk()
            ->assertJsonPath('data.subject', '')
            ->assertJsonPath('data.to', [])
            ->assertJsonPath('data.body', '<p><br></p><p><strong>Ada</strong></p>');

        $this->actingAsApi($plain)
            ->postJson('/api/email/draft')
            ->assertOk()
            ->assertJsonPath('data.body', '');

        $this->actingAsApi($withSignature)
            ->postJson('/api/email/draft', [
                'documentable_type' => 'contact',
                'documentable_id' => $contact->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.subject', '')
            ->assertJsonPath('data.to', []);

        $this->actingAsApi($withSignature)
            ->postJson('/api/email/draft', [
                'documentable_type' => 'quote',
                'documentable_id' => $quote->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.subject', 'Quote '.$quote->slug)
            ->assertJsonPath('data.to.0', 'jane@example.com');
    }

    public function test_the_user_catalog_is_limited_to_senders_and_identity_fields(): void
    {
        $sender = User::factory()->create(['role' => 'user', 'name' => 'Nora Sender', 'email' => 'nora@example.com']);
        $amy = User::factory()->create(['role' => 'user', 'name' => 'Amy Agent', 'email' => 'amy@example.com']);
        $zoe = User::factory()->create(['role' => 'user', 'name' => 'Zoe Agent', 'email' => 'zoe@example.com']);
        $blank = User::factory()->create(['role' => 'user', 'name' => 'Blank Agent', 'email' => 'blank@example.com']);
        $blank->forceFill(['email' => ''])->save();
        $removed = User::factory()->create(['role' => 'user', 'name' => 'Gone Agent', 'email' => 'gone@example.com']);
        $removed->delete();

        $this->actingAsApi($sender)->getJson('/api/catalogs/users')->assertForbidden();

        $this->grantPermission($sender, 'GET_EMAILS');
        $this->actingAsApi($sender)->getJson('/api/catalogs/users')->assertForbidden();

        $this->grantPermission($sender, 'POST_EMAIL');

        $response = $this->actingAsApi($sender)
            ->getJson('/api/catalogs/users')
            ->assertOk()
            ->assertJsonPath('data.0.id', $amy->id)
            ->assertJsonPath('data.0.name', 'Amy Agent')
            ->assertJsonPath('data.1.name', 'Nora Sender')
            ->assertJsonPath('data.2.name', 'Zoe Agent')
            ->assertJsonMissingPath('data.0.login')
            ->assertJsonMissingPath('data.0.role')
            ->assertJsonMissingPath('data.0.last_login');

        $this->assertSame(['id', 'name', 'email'], array_keys($response->json('data.0')));
        $this->assertNotContains($removed->id, array_column($response->json('data'), 'id'));
        $this->assertNotContains($blank->id, array_column($response->json('data'), 'id'));

        $this->actingAsApi($sender)
            ->getJson('/api/catalogs/users?filter[name]=Zoe&filter[email]=zoe@example.com')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $zoe->id);
    }

    public function test_the_email_catalog_returns_the_delivery_status_of_the_senders_emails(): void
    {
        $sender = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $pending = $this->storedEmail([
            'user_id' => $sender->id,
            'created_by' => $sender->id,
            'subject' => 'Quote QT-1',
            'status' => EmailStatus::Pending,
        ], '2026-12-03 10:00:00');
        $sent = $this->storedEmail([
            'user_id' => $sender->id,
            'created_by' => $sender->id,
            'sent_at' => '2026-12-03 10:00:05',
        ], '2026-12-03 10:00:00');
        $foreign = $this->storedEmail(['user_id' => $other->id, 'created_by' => $other->id], '2026-12-03 10:00:00');
        $ids = "{$sent->id},{$pending->id},{$foreign->id}";

        $this->actingAsApi($sender)->getJson("/api/catalogs/emails?filter[id]={$ids}")->assertForbidden();

        $this->grantPermission($sender, 'GET_EMAILS');
        $this->actingAsApi($sender)->getJson("/api/catalogs/emails?filter[id]={$ids}")->assertForbidden();

        $this->grantPermission($sender, 'POST_EMAIL');

        $response = $this->actingAsApi($sender)
            ->getJson("/api/catalogs/emails?filter[id]={$ids}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.subject', 'Quote QT-1')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.sent_at', null)
            ->assertJsonPath('data.1.id', $sent->id)
            ->assertJsonPath('data.1.status', 'sent');

        $this->assertSame(['id', 'subject', 'status', 'sent_at'], array_keys($response->json('data.0')));
        $this->assertNotNull($response->json('data.1.sent_at'));

        // Only a filtered lookup: never the whole history.
        $this->actingAsApi($sender)->getJson('/api/catalogs/emails')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.id');
        $this->actingAsApi($sender)->getJson('/api/catalogs/emails?filter[id]=abc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.id');
        $this->actingAsApi($sender)->getJson('/api/catalogs/emails?filter[id]='.implode(',', range(1, 51)))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.id');

        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($admin)
            ->getJson("/api/catalogs/emails?filter[id]={$foreign->id}")
            ->assertOk()
            ->assertJsonPath('data.0.id', $foreign->id);
    }

    public function test_only_admins_see_why_an_email_failed(): void
    {
        Mail::shouldReceive('send')->once()->andThrow(new TransportException('535 Authentication failed'));
        $owner = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->grantPermission($owner, 'GET_EMAILS', 'POST_EMAIL');

        $id = $this->actingAsApi($owner)
            ->postJson('/api/email', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonMissingPath('data.error')
            ->json('data.id');

        $this->actingAsApi($owner)
            ->getJson('/api/email/'.$id)
            ->assertOk()
            ->assertJsonMissingPath('data.error');

        $detail = $this->actingAsApi($admin)
            ->getJson('/api/email/'.$id)
            ->assertOk();

        $this->assertStringContainsString('535', $detail->json('data.error'));

        Email::query()->whereKey($id)->update(['status' => EmailStatus::Resend]);

        $resent = $this->actingAsApi($admin)
            ->getJson('/api/email/'.$id)
            ->assertOk()
            ->assertJsonPath('data.status', 'resend');

        $this->assertStringContainsString('535', $resent->json('data.error'));

        $list = $this->actingAsApi($admin)
            ->getJson('/api/emails')
            ->assertOk()
            ->assertJsonMissingPath('data.0.error');

        $this->assertStringNotContainsString('535', $list->getContent());
    }

    public function test_the_list_labels_the_linked_document_even_after_it_is_deleted(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['role' => 'admin']);
        $quote = $this->quoteFor($sender);
        $contact = Contact::query()->findOrFail($quote->contact_id);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload([
                'documentable_type' => 'quote',
                'documentable_id' => $quote->id,
                'attach_document_pdf' => false,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.documentable_slug', 'QT-T-000001')
            ->assertJsonPath('data.documentable_name', null);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload([
                'documentable_type' => 'contact',
                'documentable_id' => $contact->id,
            ]))
            ->assertCreated();

        $quote->delete();

        $this->actingAsApi($sender)
            ->getJson('/api/emails?sort=id')
            ->assertOk()
            ->assertJsonPath('data.0.documentable_slug', 'QT-T-000001')
            ->assertJsonPath('data.0.documentable_name', null)
            ->assertJsonPath('data.1.documentable_slug', $contact->slug)
            ->assertJsonPath('data.1.documentable_name', $contact->name);
    }

    public function test_a_copy_records_the_email_it_came_from(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $this->grantPermission($owner, 'GET_EMAILS', 'POST_EMAIL');
        $this->grantPermission($other, 'POST_EMAIL');

        $parentId = $this->actingAsApi($owner)
            ->post('/api/email', [
                ...$this->payload(['subject' => 'Original']),
                'attachments' => [
                    UploadedFile::fake()->create('one.pdf', 12, 'application/pdf'),
                    UploadedFile::fake()->create('two.pdf', 12, 'application/pdf'),
                ],
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.parent_id', null)
            ->assertJsonPath('data.parent', null)
            ->assertJsonPath('data.attachments_count', 2)
            ->json('data.id');

        $copyId = $this->actingAsApi($owner)
            ->postJson('/api/email', $this->payload(['parent_id' => $parentId]))
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $parentId)
            ->assertJsonPath('data.parent', ['id' => $parentId, 'subject' => 'Original'])
            ->json('data.id');

        $this->actingAsApi($owner)
            ->getJson('/api/email/'.$copyId)
            ->assertOk()
            ->assertJsonPath('data.parent_id', $parentId)
            ->assertJsonPath('data.parent.subject', 'Original')
            ->assertJsonPath('data.attachments_count', 0);

        $this->actingAsApi($owner)
            ->getJson('/api/emails?sort=id')
            ->assertOk()
            ->assertJsonPath('data.0.parent_id', null)
            ->assertJsonPath('data.0.parent', null)
            ->assertJsonPath('data.0.attachments_count', 2)
            ->assertJsonPath('data.1.parent_id', $parentId)
            ->assertJsonPath('data.1.parent', ['id' => $parentId, 'subject' => 'Original'])
            ->assertJsonPath('data.1.attachments_count', 0);

        $this->actingAsApi($owner)
            ->postJson('/api/email', $this->payload(['parent_id' => 999999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('parent_id');

        $this->actingAsApi($other)
            ->postJson('/api/email', $this->payload(['parent_id' => $parentId]))
            ->assertNotFound();

        $this->assertSame(2, Email::query()->count());
    }

    public function test_resending_a_failed_email_marks_it_resend(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['role' => 'admin']);
        $failed = $this->storedEmail([
            'user_id' => $sender->id,
            'created_by' => $sender->id,
            'status' => EmailStatus::Failed,
        ], '2026-11-25 09:00:00');

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['parent_id' => $failed->id, 'resend' => true]))
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $failed->id)
            ->assertJsonPath('data.status', 'sent');

        $this->assertSame(EmailStatus::Resend, $failed->fresh()->status);

        $this->actingAsApi($sender)
            ->getJson('/api/emails?filter[status]=resend')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $failed->id)
            ->assertJsonPath('data.0.status', 'resend');
    }

    public function test_a_clone_or_a_resend_of_a_sent_email_keeps_the_parent_status(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['role' => 'admin']);
        $failed = $this->storedEmail(['status' => EmailStatus::Failed], '2026-11-25 09:00:00');
        $sent = $this->storedEmail(['status' => EmailStatus::Sent], '2026-11-25 10:00:00');

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['parent_id' => $failed->id]))
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $failed->id);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['parent_id' => $sent->id, 'resend' => true]))
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $sent->id);

        $this->assertSame(EmailStatus::Failed, $failed->fresh()->status);
        $this->assertSame(EmailStatus::Sent, $sent->fresh()->status);
    }

    public function test_a_resend_requires_the_email_it_comes_from(): void
    {
        $sender = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['resend' => true]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('parent_id');

        $this->assertSame(0, Email::query()->count());
    }

    public function test_index_filters_by_recipients_senders_documents_and_dates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ada = User::factory()->create(['role' => 'user']);
        $bob = User::factory()->create(['role' => 'user']);

        $first = $this->storedEmail([
            'to' => 'jane@example.com',
            'bcc' => 'boss@example.com',
            'user_id' => $ada->id,
            'created_by' => $ada->id,
            'documentable_type' => 'quote',
            'documentable_id' => 10,
            'sent_at' => '2026-11-10 12:00:00',
        ], '2026-11-10 11:00:00');
        $second = $this->storedEmail([
            'to' => 'mark@example.com',
            'user_id' => $bob->id,
            'created_by' => $bob->id,
            'documentable_type' => 'invoice',
            'documentable_id' => 11,
            'sent_at' => '2026-11-20 12:00:00',
        ], '2026-11-20 11:00:00');
        $third = $this->storedEmail([
            'to' => 'jane@example.com',
            'user_id' => $bob->id,
            'created_by' => $bob->id,
            'documentable_type' => 'contact',
            'documentable_id' => 12,
            'status' => EmailStatus::Failed,
        ], '2026-11-25 09:00:00');

        $ids = fn (string $query): array => array_column(
            $this->actingAsApi($admin)->getJson('/api/emails?'.$query)->assertOk()->json('data'),
            'id'
        );

        $this->assertSame([$first->id, $third->id], $ids('sort=id&filter[to]=JANE'));
        $this->assertSame([$first->id], $ids('sort=id&filter[bcc]=boss'));
        $this->assertSame([$first->id], $ids('sort=id&filter[created_by]='.$ada->id));
        $this->assertSame([$first->id, $second->id, $third->id], $ids('sort=id&filter[created_by]='.$ada->id.','.$bob->id));
        $this->assertSame([$first->id, $second->id], $ids('sort=id&filter[documentable_type]=quote,invoice'));
        $this->assertSame([$third->id], $ids('sort=id&filter[status]=failed,pending'));
        $this->assertSame([$first->id], $ids('sort=id&filter[sent_at]=2026-11-01,2026-11-15'));
        $this->assertSame([$first->id, $second->id], $ids('sort=id&filter[sent_at]=2026-11-01,2026-11-30'));
        $this->assertSame([$third->id], $ids('sort=id&filter[created_at]=2026-11-24,2026-11-30'));
        $this->assertSame([$second->id, $first->id], $ids('sort=-sent_at&filter[status]=sent'));
    }

    public function test_pasted_images_are_stored_in_the_body_and_sent_inline(): void
    {
        Queue::fake();
        $png = 'data:image/png;base64,'.self::PIXEL_PNG;
        $sender = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['body' => '<p>See:</p><p><img src="'.$png.'"></p>']))
            ->assertCreated();

        $email = Email::query()->firstOrFail();
        $this->assertStringContainsString('src="'.$png.'"', $email->body);

        // A real (array) transport renders the view, which is where the images become inline parts.
        config(['mail.default' => 'array']);
        (new SendOutboundEmail($email->id))->handle();

        $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $html = (string) $sent->getHtmlBody();
        $inline = array_values(array_filter(
            $sent->getAttachments(),
            fn ($part): bool => $part->getDisposition() === 'inline'
        ));

        $this->assertStringNotContainsString('base64', $html);
        $this->assertStringContainsString('src="cid:'.$inline[0]->getContentId().'"', $html);
        $this->assertCount(1, $inline);
        $this->assertSame('image/png', $inline[0]->getMediaType().'/'.$inline[0]->getMediaSubtype());
        $this->assertSame(base64_decode(self::PIXEL_PNG), $inline[0]->getBody());
        $this->assertSame('sent', $email->refresh()->status->value);
    }

    public function test_pasted_images_share_the_attachment_limits_but_not_the_text_limit(): void
    {
        Queue::fake();
        $sender = User::factory()->create(['role' => 'admin']);
        // About 273 000 base64 characters: more than the 200 000 of text, but an image is measured in bytes.
        $image = '<p><img src="data:image/png;base64,'.base64_encode(random_bytes(200 * 1024)).'"></p>';

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['body' => '<p>Hi</p>'.$image]))
            ->assertCreated();

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['body' => '<p>'.str_repeat('a', 200001).'</p>']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');

        config(['email.max_total_kilobytes' => 100]);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['body' => '<p>Hi</p>'.$image]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachments');

        config(['email.max_total_kilobytes' => 18432, 'email.max_attachment_kilobytes' => 100]);

        $this->actingAsApi($sender)
            ->postJson('/api/email', $this->payload(['body' => '<p>Hi</p>'.$image]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'subject' => 'Hello',
            'body' => '<p class="ql-align-center">Hi</p><script>alert(1)</script>',
            'to' => ['client@example.com'],
            'bcc' => ['copy@example.com'],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function storedEmail(array $attributes, string $createdAt): Email
    {
        $email = Email::query()->create([
            'subject' => 'Stored',
            'body' => '<p>Hi</p>',
            'to' => 'client@example.com',
            'status' => EmailStatus::Sent,
            ...$attributes,
        ]);

        $email->forceFill(['created_at' => $createdAt])->save();

        return $email;
    }

    private function quoteFor(User $actor): Quote
    {
        $contact = Contact::factory()->create([
            'user_id' => $actor->id,
            'email' => 'jane@example.com',
        ]);
        $sale = Sale::query()->create([
            'slug' => 'SL-T-000001',
            'contact_id' => $contact->id,
            'user_id' => $actor->id,
            'created_by' => $actor->id,
        ]);

        return Quote::query()->create([
            'slug' => 'QT-T-000001',
            'sale_id' => $sale->id,
            'contact_id' => $contact->id,
            'expiration_date' => now()->addDays(15)->toDateString(),
            'status_id' => Status::query()->where('code', 'QT_DRAFT')->value('id'),
            'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
            'exchange_rate' => 1,
            'created_by' => $actor->id,
        ]);
    }

    private function actingAsApi(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
