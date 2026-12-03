<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Services\Llm\LlmClient;
use App\Services\Llm\LlmRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentEmailService
{
    private const SYSTEM = 'You write a short email a seller sends to a customer about one quote or invoice. '
        .'Use only the facts in the prompt; do not invent prices, dates, products or promises. '
        .'The body is HTML using only p, br, strong, em, u, s, ul, ol, li and h2. '
        .'Do not add a signature or the seller\'s name at the end.';

    public function __construct(
        private LlmClient $llm,
        private EmailHtmlSanitizer $html,
        private EmailSignature $signature,
    ) {}

    /**
     * @return array{subject: string, body: string, to: list<string>}
     */
    public function draft(Quote|Invoice $document, User $actor): array
    {
        $document->loadMissing(['contact', 'currency', 'items.product']);

        $response = $this->llm->generate(new LlmRequest(
            system: self::SYSTEM,
            prompt: $this->prompt($document, $actor),
            schema: $this->schema(),
        ));

        $data = $response->data ?? [];
        $body = $this->signature->append($this->html->clean((string) ($data['body'] ?? '')), $actor);

        if ($this->html->isBlank($body)) {
            throw ValidationException::withMessages([
                'body' => __('The message body is empty.'),
            ]);
        }

        $contactEmail = $document->contact?->email;

        return [
            'subject' => $this->subject((string) ($data['subject'] ?? ''), $document),
            'body' => $body,
            'to' => is_string($contactEmail) && filter_var($contactEmail, FILTER_VALIDATE_EMAIL) ? [$contactEmail] : [],
        ];
    }

    private function prompt(Quote|Invoice $document, User $actor): string
    {
        $kind = $document instanceof Quote ? 'quote' : 'invoice';
        $lines = $document->items
            ->map(fn (QuoteItem|InvoiceItem $item): string => '- '.($item->product?->name ?? '').' x '.$item->quantity)
            ->implode("\n");
        $locale = $document->contact?->language?->locale() ?? $actor->language?->locale() ?? 'en';

        return implode("\n", [
            'Document type: '.$kind,
            'Number: '.$document->slug,
            'Contact: '.($document->contact?->name ?? ''),
            'Currency: '.($document->currency?->slug ?? ''),
            'Total: '.$document->total,
            'Notes: '.($document->notes ?? ''),
            "Lines:\n".$lines,
            'Write every text value in '.($locale === 'es' ? 'Spanish' : 'English').'.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'subject' => ['type' => 'string'],
                'body' => ['type' => 'string'],
            ],
            'required' => ['subject', 'body'],
            'additionalProperties' => false,
        ];
    }

    private function subject(string $subject, Quote|Invoice $document): string
    {
        $subject = trim(strip_tags($subject));

        if ($subject === '') {
            $subject = ($document instanceof Quote ? __('Quote') : __('Invoice')).' '.$document->slug;
        }

        return Str::limit($subject, 255, '');
    }
}
