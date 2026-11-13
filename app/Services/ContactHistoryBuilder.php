<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Renders the contact history as compact plain text for LLM prompts.
 * Only records visible to the actor are included, so the model never sees what the user cannot.
 */
class ContactHistoryBuilder
{
    public function history(Contact $contact, User $actor): string
    {
        return implode("\n\n", [
            $this->contactSection($contact),
            $this->section('Notes', $this->logs($contact, $actor)),
            $this->section('Events (calls, meetings, emails)', $this->events($contact, $actor)),
            $this->section('Opportunities', $this->opportunities($contact, $actor)),
            $this->section('Invoices', $this->invoices($contact, $actor)),
        ]);
    }

    public function productCatalog(): string
    {
        $lines = Product::query()
            ->with('currency')
            ->orderBy('name')
            ->limit(config('llm.history.products'))
            ->get()
            ->map(fn (Product $product): string => "- product_id {$product->id}: {$product->name}"
                ." ({$product->type?->value}, {$product->price_unit} {$product->currency?->slug})"
                .$this->suffix($product->description));

        return $this->section('Product catalog', $lines);
    }

    public function eventTypeCatalog(): string
    {
        $lines = EventType::query()
            ->orderBy('id')
            ->get()
            ->map(fn (EventType $type): string => "- event_type_id {$type->id}: {$type->name} ({$type->code})");

        return $this->section('Event types', $lines);
    }

    public function openEvents(Contact $contact, User $actor): string
    {
        $lines = $contact->events()
            ->visibleTo($actor)
            ->open()
            ->with(['eventType', 'status'])
            ->orderBy('start_at')
            ->get()
            ->map(fn (Event $event): string => $this->eventLine($event));

        return $this->section('Pending events already scheduled', $lines);
    }

    public function eventDetail(Event $event): string
    {
        $event->loadMissing(['eventType', 'status', 'opportunity']);

        return $this->section('Base event for the follow-up', collect([
            $this->eventLine($event),
            'Location: '.($event->location ?: '-'),
            'Related opportunity: '.($event->opportunity?->name ?? '-'),
        ]));
    }

    private function contactSection(Contact $contact): string
    {
        $contact->loadMissing(['status', 'business', 'contactOrigin', 'tags', 'companyContact']);

        return $this->section('Contact', collect([
            "Name: {$contact->name}",
            "Type: {$contact->type}",
            'Job title: '.($contact->job_title ?: '-'),
            'Company: '.($contact->companyContact?->name ?? '-'),
            'Stage: '.($contact->client_at ? "customer since {$contact->client_at->toDateString()}" : 'prospect'),
            'Status: '.($contact->status?->name ?? '-'),
            'Business: '.($contact->business?->name ?? '-'),
            'Origin: '.($contact->contactOrigin?->name ?? '-'),
            'Tags: '.($contact->tags->pluck('name')->implode(', ') ?: '-'),
            'Preferred contact method: '.($contact->contact_method?->value ?? '-'),
            'Score: '.($contact->score ?? '-'),
            'Description: '.$this->clean($contact->description),
            'Notes: '.$this->clean($contact->notes),
        ]));
    }

    /**
     * @return Collection<int, string>
     */
    private function logs(Contact $contact, User $actor): Collection
    {
        return $contact->logs()
            ->visibleTo($actor)
            ->with('createdBy')
            ->latest()
            ->limit(config('llm.history.logs'))
            ->get()
            ->map(fn (ContactLog $log): string => "- {$this->date($log->created_at)}"
                ." [{$log->priority?->value}] {$log->name}: {$this->clean($log->description)}"
                .$this->suffix($log->comment, 'comment')
                .' (by '.($log->createdBy?->name ?? '-').')');
    }

    /**
     * @return Collection<int, string>
     */
    private function events(Contact $contact, User $actor): Collection
    {
        return $contact->events()
            ->visibleTo($actor)
            ->with(['eventType', 'status'])
            ->latest('start_at')
            ->limit(config('llm.history.events'))
            ->get()
            ->map(fn (Event $event): string => $this->eventLine($event));
    }

    private function eventLine(Event $event): string
    {
        $duration = $event->duration_seconds ? round($event->duration_seconds / 60).' min' : '-';

        return "- event_id {$event->id} | {$this->date($event->start_at, true)}"
            .' | '.($event->eventType?->name ?? '-')
            .' | '.($event->direction?->value ?? '-')
            .' | status: '.($event->status?->name ?? '-')
            .' | outcome: '.($event->outcome?->value ?? '-')
            ." | duration: {$duration}"
            ." | {$event->name}: {$this->clean($event->description)}"
            .$this->suffix($event->notes, 'notes');
    }

    /**
     * @return Collection<int, string>
     */
    private function opportunities(Contact $contact, User $actor): Collection
    {
        return $contact->opportunities()
            ->visibleTo($actor)
            ->with(['status', 'lostReason', 'currency'])
            ->latest()
            ->limit(config('llm.history.opportunities'))
            ->get()
            ->map(fn (Opportunity $opportunity): string => "- {$this->date($opportunity->created_at)}"
                ." {$opportunity->name}: {$opportunity->amount} {$opportunity->currency?->slug}"
                .' | status: '.($opportunity->status?->name ?? '-')
                .' | expected close: '.($opportunity->expected_close_date?->toDateString() ?? '-')
                .' | closed: '.($opportunity->closed_at?->toDateString() ?? '-')
                .$this->suffix($opportunity->lostReason?->name, 'lost reason')
                .$this->suffix($opportunity->description));
    }

    /**
     * @return Collection<int, string>
     */
    private function invoices(Contact $contact, User $actor): Collection
    {
        return $contact->invoices()
            ->visibleTo($actor)
            ->with(['status', 'currency', 'items.product'])
            ->latest('invoice_date')
            ->limit(config('llm.history.invoices'))
            ->get()
            ->map(fn (Invoice $invoice): string => "- {$this->date($invoice->invoice_date)}"
                ." total {$invoice->total} {$invoice->currency?->slug}"
                .' | status: '.($invoice->status?->name ?? '-')
                .' | items: '.$invoice->items
                    ->map(fn ($item): string => ($item->product?->name ?? $item->description)." x{$item->quantity}")
                    ->implode(', '));
    }

    /**
     * @param  Collection<int, string>  $lines
     */
    private function section(string $title, Collection $lines): string
    {
        return "## {$title}\n".($lines->isEmpty() ? '(none)' : $lines->implode("\n"));
    }

    private function suffix(?string $value, ?string $label = null): string
    {
        $value = $this->clean($value);

        if ($value === '-') {
            return '';
        }

        return ' | '.($label === null ? $value : "{$label}: {$value}");
    }

    private function clean(?string $value): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $value)));

        return $text === '' ? '-' : $text;
    }

    private function date(mixed $value, bool $withTime = false): string
    {
        if (! $value instanceof CarbonInterface) {
            return '-';
        }

        return $withTime ? $value->format('Y-m-d H:i') : $value->toDateString();
    }
}
