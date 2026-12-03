<?php

namespace App\Jobs;

use App\Enums\EmailStatus;
use App\Mail\OutboundEmail;
use App\Models\Email;
use App\Models\Invoice;
use App\Models\Quote;
use App\Services\InvoiceService;
use App\Services\QuoteService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendOutboundEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // Bounds a hung SMTP connection even under a worker started without --timeout; stays below the 60 s worker
    // default and the 90 s retry_after so the job is not picked up twice.
    public int $timeout = 50;

    public function __construct(public int $emailId, public bool $sendsDocumentPdf = false)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $email = Email::query()->with('attachments')->find($this->emailId);

        if ($email === null || $email->status !== EmailStatus::Pending) {
            return;
        }

        try {
            Mail::send(new OutboundEmail($email));

            $email->update([
                'status' => EmailStatus::Sent,
                'sent_at' => now(),
                'error' => null,
            ]);
        } catch (Throwable $exception) {
            $this->markFailed($exception);

            report($exception);

            return;
        }

        if ($this->sendsDocumentPdf) {
            $this->advanceDocumentStatus($email);
        }
    }

    /**
     * Runs when the queue gives up on the job (timeout, killed worker), where handle() never reached its catch.
     */
    public function failed(?Throwable $exception): void
    {
        $this->markFailed($exception);
    }

    private function markFailed(?Throwable $exception): void
    {
        Email::query()
            ->whereKey($this->emailId)
            ->where('status', EmailStatus::Pending)
            ->update([
                'status' => EmailStatus::Failed,
                'error' => Str::limit($exception?->getMessage() ?? '', 2000, ''),
            ]);
    }

    /**
     * Only after delivery: a failed email leaves the document as it was, and resending it advances it then.
     */
    private function advanceDocumentStatus(Email $email): void
    {
        $document = $email->documentable;
        $sender = $email->user;

        if ($sender === null) {
            return;
        }

        if ($document instanceof Quote) {
            app(QuoteService::class)->markSent($document, $sender);
        } elseif ($document instanceof Invoice) {
            app(InvoiceService::class)->markIssued($document, $sender);
        }
    }
}
