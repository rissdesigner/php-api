<?php

namespace Database\Seeders;

use App\Enums\EventDirection;
use App\Enums\EventOutcome;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\EventType;
use App\Models\Invoice;
use App\Models\LostReason;
use App\Models\Opportunity;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Status;
use App\Models\User;
use App\Services\EventService;
use App\Services\InvoiceService;
use App\Services\OpportunityService;
use App\Services\PaymentService;
use App\Services\QuoteService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Volume demo data built through the services, so folios, totals, sales and status changes follow the real rules:
 * invoicing a quote accepts it, wins its opportunity and makes the contact a client; a full payment marks the invoice paid.
 */
class CrmBulkDemoSeeder extends Seeder
{
    private const OPPORTUNITIES = 60;

    private const QUOTES = 50;

    private const INVOICES = 40;

    private const PAYMENTS = 30;

    private const EVENTS = 40;

    /** @var Collection<string, int> */
    private Collection $statuses;

    /** @var Collection<int, Product> */
    private Collection $products;

    private int $currencyId;

    public function __construct(
        private OpportunityService $opportunities,
        private QuoteService $quotes,
        private InvoiceService $invoices,
        private PaymentService $payments,
        private EventService $events,
    ) {}

    public function run(): void
    {
        $actor = User::query()->where('role', 'admin')->first() ?? User::query()->first();
        // Skips the contacts CrmDemoSeeder uses, so each opportunity opens its own sale.
        $contacts = Contact::query()->orderBy('id')->skip(CrmDemoSeeder::CONTACTS)->take(self::OPPORTUNITIES)->get();
        $this->products = Product::query()->get();

        if ($actor === null || $this->products->isEmpty() || $contacts->count() < self::OPPORTUNITIES) {
            return;
        }

        $this->statuses = Status::query()->pluck('id', 'code');
        $this->currencyId = Currency::query()->where('slug', 'MXN')->firstOrFail()->id;

        $opportunities = $contacts->values()->map(
            fn (Contact $contact, int $index): Opportunity => $this->seedSale($contact, $index, $actor)
        );

        $this->seedEvents($opportunities, EventType::query()->get(), $actor);
    }

    /**
     * The first QUOTES opportunities get a quote, the first INVOICES of those are invoiced and the first PAYMENTS paid.
     */
    private function seedSale(Contact $contact, int $index, User $actor): Opportunity
    {
        $opportunity = $this->seedOpportunity($contact, $index, $actor);

        if ($index >= self::QUOTES) {
            return $opportunity;
        }

        $quote = $this->seedQuote($opportunity, $this->quoteStatus($index), $actor);

        if ($index >= self::INVOICES) {
            return $opportunity;
        }

        $invoice = $this->seedInvoice($quote, $actor);

        if ($index < self::PAYMENTS) {
            $this->seedPayment($invoice, $actor);
        }

        return $opportunity;
    }

    private function seedOpportunity(Contact $contact, int $index, User $actor): Opportunity
    {
        $code = $this->opportunityStatus($index);

        return $this->opportunities->create([
            'contact_id' => $contact->id,
            'name' => 'Opportunity for '.$contact->name,
            'description' => fake()->optional()->sentence(),
            'currency_id' => $this->currencyId,
            'amount' => fake()->randomFloat(2, 5000, 80000),
            'score' => fake()->numberBetween(1, 5),
            'user_id' => $contact->user_id ?? $actor->id,
            'status_id' => $this->statuses[$code],
            'lost_reason_id' => $code === 'OPP_LOST' ? LostReason::query()->inRandomOrder()->value('id') : null,
            'expected_close_date' => now()->addDays(fake()->numberBetween(-30, 90))->toDateString(),
        ], $actor);
    }

    /**
     * Quoted opportunities stay in an open stage (invoicing wins them); the rest are lost or still prospecting.
     */
    private function opportunityStatus(int $index): string
    {
        if ($index < self::QUOTES) {
            return ['OPP_INITIAL_CONTACT', 'OPP_PROPOSAL', 'OPP_NEGOTIATION', 'OPP_QUOTE_SENT'][$index % 4];
        }

        return $index % 2 === 0 ? 'OPP_LOST' : 'OPP_PROSPECTING';
    }

    private function quoteStatus(int $index): string
    {
        return $index < self::INVOICES
            ? 'QT_SENT'
            : ['QT_SENT', 'QT_DRAFT', 'QT_REJECTED', 'QT_EXPIRED'][$index % 4];
    }

    private function seedQuote(Opportunity $opportunity, string $code, User $actor): Quote
    {
        $items = $this->products->random(fake()->numberBetween(1, 2))
            ->map(fn (Product $product): array => ['product_id' => $product->id, 'quantity' => fake()->numberBetween(1, 5)])
            ->values()
            ->all();

        return $this->quotes->create([
            'contact_id' => $opportunity->contact_id,
            'sale_id' => $opportunity->sale_id,
            'expiration_date' => now()->addDays(fake()->numberBetween(-10, 45))->toDateString(),
            'status_id' => $this->statuses[$code],
            'currency_id' => $this->currencyId,
            'items' => $items,
        ], $actor);
    }

    /**
     * Dated in the last 90 days with 30 days of credit, so part of the unpaid ones are overdue.
     */
    private function seedInvoice(Quote $quote, User $actor): Invoice
    {
        $invoiceDate = CarbonImmutable::now()->subDays(fake()->numberBetween(0, 90));

        return $this->invoices->create([
            'contact_id' => $quote->contact_id,
            'sale_id' => $quote->sale_id,
            'quote_id' => $quote->id,
            'invoice_date' => $invoiceDate->toDateString(),
            'due_date' => $invoiceDate->addDays(30)->toDateString(),
            'status_id' => $this->statuses['INV_ISSUED'],
            'currency_id' => $this->currencyId,
            'items' => $quote->items
                ->map(fn (QuoteItem $item): array => ['product_id' => $item->product_id, 'quantity' => (float) $item->quantity])
                ->all(),
        ], $actor);
    }

    private function seedPayment(Invoice $invoice, User $actor): void
    {
        $this->payments->create([
            'invoice_id' => $invoice->id,
            'contact_id' => $invoice->contact_id,
            'status_id' => $this->statuses['PAY_APPLIED'],
            'payment_date' => fake()->dateTimeBetween($invoice->invoice_date, 'now')->format('Y-m-d'),
            'amount' => $invoice->total,
            'currency_id' => $this->currencyId,
            'payment_method_id' => PaymentMethod::query()->inRandomOrder()->value('id'),
            'reference' => fake()->bothify('TRX-########'),
        ], $actor);
    }

    /**
     * One event per day, from 20 days ago to 19 days ahead: past ones are closed, upcoming ones are open.
     * Separate days keep each seller free of overlapping events.
     *
     * @param  Collection<int, Opportunity>  $opportunities
     * @param  Collection<int, EventType>  $types
     */
    private function seedEvents(Collection $opportunities, Collection $types, User $actor): void
    {
        for ($index = 0; $index < self::EVENTS; $index++) {
            $opportunity = $opportunities[$index % $opportunities->count()];
            $type = $types->random();
            $startAt = CarbonImmutable::today()->addDays($index - 20)->setTime(9 + $index % 8, 0);
            $endAt = $startAt->addMinutes(fake()->randomElement([15, 30, 45, 60]));
            $past = $endAt->isPast();
            $code = $past
                ? fake()->randomElement(['EV_COMPLETED', 'EV_COMPLETED', 'EV_COMPLETED', 'EV_CANCELLED'])
                : fake()->randomElement(['EV_PENDING', 'EV_PENDING', 'EV_RESCHEDULED']);

            $this->events->create([
                'contact_id' => $opportunity->contact_id,
                'name' => $type->name.' with '.$opportunity->contact->name,
                'event_type_id' => $type->id,
                'status_id' => $this->statuses[$code],
                'direction' => $type->code === 'call' ? fake()->randomElement(EventDirection::cases())->value : null,
                'outcome' => $type->code === 'call' && $past ? fake()->randomElement(EventOutcome::cases())->value : null,
                'description' => fake()->optional()->sentence(),
                'start_at' => $startAt->toDateTimeString(),
                'end_at' => $endAt->toDateTimeString(),
                'completed_at' => $code === 'EV_COMPLETED' ? $endAt->toDateTimeString() : null,
                'opportunity_id' => $index % 2 === 0 ? $opportunity->id : null,
                'user_id' => $opportunity->contact->user_id ?? $actor->id,
            ], $actor);
        }
    }
}
