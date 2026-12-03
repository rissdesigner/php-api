<?php

namespace App\Mail;

use App\Models\Email;
use App\Models\EmailAttachment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OutboundEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Email $email) {}

    public function envelope(): Envelope
    {
        $sender = User::withTrashed()->find($this->email->created_by);

        return new Envelope(
            from: new Address(
                (string) config('mail.from.address'),
                $sender?->name ?: (string) config('mail.from.name'),
            ),
            to: $this->split($this->email->to),
            bcc: $this->split($this->email->bcc),
            replyTo: $sender?->email ? [new Address($sender->email, $sender->name)] : [],
            subject: $this->email->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.outbound',
            with: ['body' => $this->email->body],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->email->attachments
            ->map(fn (EmailAttachment $file): Attachment => Attachment::fromStorageDisk('local', $file->path)
                ->as($file->original_name)
                ->withMime($file->mime))
            ->all();
    }

    /**
     * @return list<string>
     */
    private function split(?string $addresses): array
    {
        if ($addresses === null || $addresses === '') {
            return [];
        }

        return array_values(array_filter(array_map(trim(...), explode(',', $addresses))));
    }
}
