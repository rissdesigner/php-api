<?php

namespace App\Services;

use App\Enums\EmailDocumentType;
use App\Enums\EmailStatus;
use App\Jobs\SendOutboundEmail;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailAttachment;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\User;
use App\Services\Email\InlineImages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmailService
{
    public function __construct(
        private EmailHtmlSanitizer $html,
        private EmailSignature $signature,
        private DocumentPdfService $documents,
        private ContactLogService $contactLogs,
        private SaleLogService $saleLogs,
    ) {}

    /**
     * The body is stored as received, including any signature added earlier. Images pasted into it stay as
     * data: URIs and are sent inline (InlineImages); they count toward the total size with the attachments.
     * From stays the system address so SPF and DKIM still pass; the user's name and reply-to identify the sender.
     *
     * @param  list<string>  $to
     * @param  list<string>  $bcc
     * @param  list<UploadedFile|array{path: string, disk?: string, original_name?: string, mime?: string}>  $attachments
     */
    public function send(
        string $subject,
        string $body,
        array $to,
        array $bcc,
        User $sender,
        array $attachments = [],
        ?Model $document = null,
        bool $attachDocumentPdf = true,
        ?Email $parent = null,
        bool $resend = false,
    ): Email {
        $body = $this->html->cleanBody($body);
        $recipients = $this->addresses($to);
        $copies = $this->addresses($bcc);

        $this->guardMessage($body, $recipients, $copies, $document);
        $inlineBytes = $this->guardInlineImages($body);
        // The PDF is not one of the sender's files: max_attachments leaves it out, the total size does not.
        $bytes = $this->guardAttachments($attachments, $inlineBytes);
        $pdf = $this->documentPdf($document, $attachDocumentPdf);

        if ($pdf !== null) {
            $this->guardTotalSize(
                $bytes + $this->guardAttachment($pdf),
                includesDocumentPdf: true,
                includesInlineImages: $inlineBytes > 0,
            );
            $attachments = [$pdf, ...$attachments];
        }

        $sendsDocumentPdf = $pdf !== null;
        $email = DB::transaction(function () use ($subject, $body, $recipients, $copies, $sender, $attachments, $document, $sendsDocumentPdf, $parent, $resend): Email {
            $email = $this->store($subject, $body, $recipients, $copies, $sender, $document, $parent);
            $this->storeAttachments($email, $attachments, $sender);

            if ($resend && $parent !== null) {
                $this->markResent($parent);
            }

            if ($document !== null) {
                $this->recordDocumentNote($email, $document, $sender);
            }

            SendOutboundEmail::dispatch($email->id, $sendsDocumentPdf);

            return $email;
        });

        return $email->refresh()->load(['attachments.createdBy', 'createdBy']);
    }

    /**
     * @return array{subject: string, body: string, to: list<string>}
     */
    public function draft(?Model $document, User $actor): array
    {
        if ($document !== null && ! $document instanceof Contact) {
            $document->loadMissing('contact');
        }

        return [
            'subject' => $this->draftSubject($document),
            'body' => $this->signature->append('', $actor),
            'to' => $this->draftRecipients($document),
        ];
    }

    /**
     * @param  list<string>  $recipients
     * @param  list<string>  $copies
     */
    private function guardMessage(string $body, array $recipients, array $copies, ?Model $document): void
    {
        if ($this->html->isBlank($body)) {
            throw ValidationException::withMessages([
                'body' => __('The message body is empty.'),
            ]);
        }

        if ($recipients === []) {
            throw ValidationException::withMessages([
                'to' => __('validation.required', ['attribute' => 'to']),
            ]);
        }

        $max = (int) config('email.max_recipients');

        if (count($recipients) + count($copies) > $max) {
            throw ValidationException::withMessages([
                'to' => __('The number of recipients must not exceed :max.', ['max' => $max]),
            ]);
        }

        if ($document === null) {
            return;
        }

        if (! in_array($document->getMorphClass(), EmailDocumentType::aliases(), true) || $document->getKey() === null) {
            throw ValidationException::withMessages([
                'documentable_id' => __('The selected document does not exist.'),
            ]);
        }
    }

    /**
     * @param  list<string>  $recipients
     * @param  list<string>  $copies
     */
    private function store(
        string $subject,
        string $body,
        array $recipients,
        array $copies,
        User $sender,
        ?Model $document,
        ?Email $parent,
    ): Email {
        return Email::query()->create([
            'parent_id' => $parent?->id,
            'user_id' => $sender->id,
            'subject' => $subject,
            'body' => $body,
            'to' => implode(',', $recipients),
            'bcc' => $copies === [] ? null : implode(',', $copies),
            'documentable_type' => $document?->getMorphClass(),
            'documentable_id' => $document?->getKey(),
            'status' => EmailStatus::Pending,
            'created_by' => $sender->id,
        ]);
    }

    /**
     * Only a failed parent changes: resending a sent or pending email keeps its status.
     */
    private function markResent(Email $parent): void
    {
        Email::query()
            ->whereKey($parent->id)
            ->where('status', EmailStatus::Failed)
            ->update(['status' => EmailStatus::Resend]);
    }

    /**
     * @return array{path: string, original_name: string, mime: string}|null
     */
    private function documentPdf(?Model $document, bool $attachDocumentPdf): ?array
    {
        if (! $this->attachesDocumentPdf($document, $attachDocumentPdf)) {
            return null;
        }

        return [
            'path' => $this->storePdf($document),
            'original_name' => $document->slug.'.pdf',
            'mime' => 'application/pdf',
        ];
    }

    private function attachesDocumentPdf(?Model $document, bool $attachDocumentPdf): bool
    {
        return $attachDocumentPdf && ($document instanceof Quote || $document instanceof Invoice);
    }

    private function storePdf(Quote|Invoice $document): string
    {
        if ($document instanceof Quote) {
            $path = "documents/quotes/{$document->slug}.pdf";
            $this->documents->render($this->documents->quoteData($document), $path);

            return $path;
        }

        $path = "documents/invoices/{$document->slug}.pdf";
        $this->documents->render($this->documents->invoiceData($document), $path);

        return $path;
    }

    private function recordDocumentNote(Email $email, Model $document, User $sender): void
    {
        // Written when the email is queued, before delivery: the linked email's status tells whether it was sent.
        $name = Str::limit(__('Email: :subject', ['subject' => $email->subject]), 255, '');
        $description = __('To: :to', ['to' => $email->to]);

        if (filled($email->bcc)) {
            $description .= "\n".__('BCC: :bcc', ['bcc' => $email->bcc]);
        }

        if ($document instanceof Contact) {
            $this->contactLogs->record($document, $name, $sender, $description, $email->id);

            return;
        }

        if ($document instanceof Event) {
            $contact = $document->contact;

            if ($contact !== null) {
                $this->contactLogs->record($contact, $name, $sender, $description, $email->id);
            }

            return;
        }

        if ($document->getAttribute('sale_id') === null) {
            return;
        }

        $this->saleLogs->record((int) $document->getAttribute('sale_id'), $name, $sender, $description, $email->id);
    }

    private function draftSubject(?Model $document): string
    {
        if ($document === null) {
            return '';
        }

        $label = EmailDocumentType::tryFrom($document->getMorphClass())?->subjectLabel();

        if ($label === null) {
            return '';
        }

        return Str::limit(trim($label.' '.$document->getAttribute('slug')), 255, '');
    }

    /**
     * @return list<string>
     */
    private function draftRecipients(?Model $document): array
    {
        if ($document === null) {
            return [];
        }

        $contact = $document instanceof Contact ? $document : $document->contact;
        $email = $contact?->email;

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? [$email] : [];
    }

    /**
     * @param  list<string>  $addresses
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        $unique = [];

        foreach ($addresses as $address) {
            $address = trim($address);

            if ($address !== '') {
                $unique[strtolower($address)] = $address;
            }
        }

        return array_values($unique);
    }

    /**
     * Images pasted into the body are sent inline: each one has the per-file limit and, unlike attachments,
     * no count limit.
     *
     * @return int Their total size in bytes.
     */
    private function guardInlineImages(string $body): int
    {
        $sizes = InlineImages::sizes($body);
        $maxKilobytes = (int) config('email.max_attachment_kilobytes');

        foreach ($sizes as $size) {
            if ($size > $maxKilobytes * 1024) {
                throw ValidationException::withMessages([
                    'body' => __('Each image in the message must not exceed :max MB.', [
                        'max' => (int) round($maxKilobytes / 1024),
                    ]),
                ]);
            }
        }

        return array_sum($sizes);
    }

    /**
     * @param  list<UploadedFile|array{path: string, disk?: string, original_name?: string, mime?: string}>  $attachments
     * @param  int  $inlineBytes  Images pasted into the body, which share the total size.
     * @return int Total size in bytes, inline images included.
     */
    private function guardAttachments(array $attachments, int $inlineBytes = 0): int
    {
        $maxCount = (int) config('email.max_attachments');

        if (count($attachments) > $maxCount) {
            throw ValidationException::withMessages([
                'attachments' => __('validation.max.array', [
                    'attribute' => 'attachments',
                    'max' => $maxCount,
                ]),
            ]);
        }

        $total = $inlineBytes;

        foreach ($attachments as $attachment) {
            $total += $this->guardAttachment($attachment);
        }

        $this->guardTotalSize($total, includesInlineImages: $inlineBytes > 0);

        return $total;
    }

    private function guardTotalSize(int $bytes, bool $includesDocumentPdf = false, bool $includesInlineImages = false): void
    {
        $maxKilobytes = (int) config('email.max_total_kilobytes');

        if ($bytes <= $maxKilobytes * 1024) {
            return;
        }

        $replace = ['max' => (int) round($maxKilobytes / 1024)];

        $message = match (true) {
            $includesDocumentPdf && $includesInlineImages => __('The total size of the attachments, the images in the message and the document PDF must not exceed :max MB.', $replace),
            $includesDocumentPdf => __('The total size of the attachments, including the document PDF, must not exceed :max MB.', $replace),
            $includesInlineImages => __('The total size of the attachments and the images in the message must not exceed :max MB.', $replace),
            default => __('The total size of the attachments must not exceed :max MB.', $replace),
        };

        throw ValidationException::withMessages(['attachments' => $message]);
    }

    /**
     * @param  UploadedFile|array{path: string, disk?: string, original_name?: string, mime?: string}  $attachment
     */
    private function guardAttachment(UploadedFile|array $attachment): int
    {
        $extension = strtolower($this->originalName($attachment) ? pathinfo($this->originalName($attachment), PATHINFO_EXTENSION) : '');

        if (! in_array($extension, config('email.allowed_extensions'), true)) {
            throw ValidationException::withMessages([
                'attachments' => __('This attachment type is not allowed.'),
            ]);
        }

        $size = $this->size($attachment);
        $maxFile = (int) config('email.max_attachment_kilobytes') * 1024;

        if ($size > $maxFile) {
            throw ValidationException::withMessages([
                'attachments' => __('validation.max.file', [
                    'attribute' => 'attachments',
                    'max' => (int) config('email.max_attachment_kilobytes'),
                ]),
            ]);
        }

        return $size;
    }

    /**
     * @param  list<UploadedFile|array{path: string, disk?: string, original_name?: string, mime?: string}>  $attachments
     */
    private function storeAttachments(Email $email, array $attachments, User $sender): void
    {
        foreach ($attachments as $attachment) {
            $this->storeAttachment($email, $attachment, $sender);
        }
    }

    /**
     * @param  UploadedFile|array{path: string, disk?: string, original_name?: string, mime?: string}  $attachment
     */
    private function storeAttachment(Email $email, UploadedFile|array $attachment, User $sender): void
    {
        if ($attachment instanceof UploadedFile) {
            $path = Storage::disk('local')->putFile("emails/{$email->id}", $attachment);
            $mime = $attachment->getMimeType() ?: 'application/octet-stream';
            $size = (int) $attachment->getSize();
        } else {
            [$path, $mime, $size] = $this->copyGeneratedFile($email, $attachment);
        }

        EmailAttachment::query()->create([
            'email_id' => $email->id,
            'path' => $path,
            'original_name' => $this->originalName($attachment),
            'mime' => $mime,
            'size' => $size,
            'created_by' => $sender->id,
        ]);
    }

    /**
     * @param  array{path: string, disk?: string, original_name?: string, mime?: string}  $attachment
     * @return array{0: string, 1: string, 2: int}
     */
    private function copyGeneratedFile(Email $email, array $attachment): array
    {
        $disk = $attachment['disk'] ?? 'local';
        $source = $attachment['path'];
        $extension = strtolower(pathinfo($this->originalName($attachment), PATHINFO_EXTENSION));
        $stored = "emails/{$email->id}/".Str::random(40).($extension !== '' ? '.'.$extension : '');

        if ($disk === 'local') {
            Storage::disk('local')->copy($source, $stored);
        } else {
            $stream = Storage::disk($disk)->readStream($source);

            if ($stream === null) {
                throw ValidationException::withMessages([
                    'attachments' => __('The attachment could not be read.'),
                ]);
            }

            Storage::disk('local')->writeStream($stored, $stream);
        }

        $mime = $attachment['mime'] ?? Storage::disk($disk)->mimeType($source) ?: 'application/octet-stream';

        return [$stored, $mime, Storage::disk($disk)->size($source)];
    }

    /**
     * @param  UploadedFile|array{path: string, disk?: string, original_name?: string, mime?: string}  $attachment
     */
    private function originalName(UploadedFile|array $attachment): string
    {
        if ($attachment instanceof UploadedFile) {
            return $attachment->getClientOriginalName();
        }

        return $attachment['original_name'] ?? basename($attachment['path']);
    }

    /**
     * @param  UploadedFile|array{path: string, disk?: string, original_name?: string, mime?: string}  $attachment
     */
    private function size(UploadedFile|array $attachment): int
    {
        if ($attachment instanceof UploadedFile) {
            return (int) $attachment->getSize();
        }

        $disk = $attachment['disk'] ?? 'local';

        if (! Storage::disk($disk)->exists($attachment['path'])) {
            throw ValidationException::withMessages([
                'attachments' => __('The attachment could not be read.'),
            ]);
        }

        return Storage::disk($disk)->size($attachment['path']);
    }
}
