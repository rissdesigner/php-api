<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceAttachment;
use App\Models\InvoiceItem;
use App\Models\InvoiceItemTax;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\Status;
use App\Models\User;
use App\Services\Concerns\GuardsLockedRecords;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    use GuardsLockedRecords;

    public function __construct(
        private SaleService $sales,
        private SequenceService $sequences,
        private DocumentTotalsCalculator $totals,
        private SaleLogService $logs,
        private QuoteService $quotes,
        private OpportunityService $opportunities,
        private ContactService $contacts,
        private ExchangeRateService $exchangeRates,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($data, $actor): Invoice {
            $contact = Contact::query()->findOrFail($data['contact_id']);
            $status = $this->resolveStatus($data['status_id']);
            $currency = Currency::query()->findOrFail($data['currency_id']);

            $sale = isset($data['sale_id'])
                ? Sale::query()->findOrFail($data['sale_id'])
                : $this->sales->openForContact($contact, $actor);

            if ($sale->contact_id !== $contact->id) {
                throw ValidationException::withMessages([
                    'contact_id' => __('The contact does not belong to this sale.'),
                ]);
            }

            $quote = empty($data['quote_id']) ? null : Quote::query()->findOrFail($data['quote_id']);

            if ($quote !== null && $quote->sale_id !== $sale->id) {
                throw ValidationException::withMessages([
                    'quote_id' => __('The quote does not belong to this sale.'),
                ]);
            }

            $itemsInput = $this->normalizeItems($data['items'] ?? []);
            $totals = $this->totals->calculate($itemsInput);

            $invoice = Invoice::query()->create([
                'slug' => $this->sequences->generateFolio('invoice'),
                'sale_id' => $sale->id,
                'contact_id' => $contact->id,
                'quote_id' => $data['quote_id'] ?? null,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'],
                'status_id' => $status->id,
                'paid_at' => $status->status === StatusLifecycle::Completed ? now() : null,
                'currency_id' => $currency->id,
                'exchange_rate' => $this->exchangeRates->rateFor($currency),
                'subtotal' => $totals['subtotal'],
                'discount' => $totals['discount'],
                'tax' => $totals['tax'],
                'total' => $totals['total'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->persistItems($invoice, $data['items'] ?? [], $totals['items']);

            if ($quote !== null && in_array($status->status, [StatusLifecycle::Draft, StatusLifecycle::Active, StatusLifecycle::Freeze, StatusLifecycle::Completed], true)) {
                $this->acceptQuote($quote, $invoice, $actor);
            }

            return $invoice->load('items.taxes');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Invoice $invoice, array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $actor): Invoice {
            $previous = $invoice->status;
            $this->assertEditable($previous);
            $this->assertHasNoBlockingDocuments($invoice->hasBlockingPayment());
            $status = $this->resolveStatus($data['status_id']);
            $statusChanged = (int) $invoice->status_id !== $status->id;
            $currency = Currency::query()->findOrFail($data['currency_id']);
            $itemsInput = $this->normalizeItems($data['items']);
            $totals = $this->totals->calculate($itemsInput);

            $invoice->fill([
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'],
                'status_id' => $status->id,
                'currency_id' => $currency->id,
                'exchange_rate' => $this->exchangeRates->rateFor($currency),
                'subtotal' => $totals['subtotal'],
                'discount' => $totals['discount'],
                'tax' => $totals['tax'],
                'total' => $totals['total'],
                'notes' => $data['notes'] ?? null,
                'paid_at' => $this->resolvePaidAt($invoice, $status),
            ]);
            $invoice->save();

            $invoice->items()->each(function (InvoiceItem $item): void {
                $item->taxes()->delete();
                $item->delete();
            });

            $this->persistItems($invoice, $data['items'], $totals['items']);

            if ($statusChanged) {
                $this->logs->recordStatusChange($invoice->sale_id, $previous, $status, $actor);
            }

            return $invoice->load('items.taxes');
        });
    }

    /**
     * Changes only the status: items, totals and exchange rate stay as they are.
     */
    public function updateStatus(Invoice $invoice, int $statusId, User $actor): Invoice
    {
        return DB::transaction(function () use ($invoice, $statusId, $actor): Invoice {
            $previous = $invoice->status;
            $status = $this->resolveStatus($statusId);

            if ((int) $invoice->status_id === $status->id) {
                return $invoice;
            }

            $this->assertHasNoBlockingDocuments($invoice->hasBlockingPayment());

            $invoice->update([
                'status_id' => $status->id,
                'paid_at' => $this->resolvePaidAt($invoice, $status),
            ]);
            $this->logs->recordStatusChange($invoice->sale_id, $previous, $status, $actor);

            return $invoice;
        });
    }

    /**
     * Moves an invoice that comes before Issued in the status order to Issued. Skipped rather than rejected when
     * a payment locks the status, because it runs once the email has already gone out.
     */
    public function markIssued(Invoice $invoice, User $actor): void
    {
        $issued = Status::query()->where('code', 'INV_ISSUED')->first();

        if ($issued === null || ! $invoice->canChangeStatus() || ($invoice->status?->order ?? 0) >= $issued->order) {
            return;
        }

        $this->updateStatus($invoice, $issued->id, $actor);
    }

    public function destroy(Invoice $invoice, User $actor, string $reason): void
    {
        if ($invoice->status?->status === StatusLifecycle::Freeze) {
            throw ValidationException::withMessages([
                'status_id' => __('The record cannot be deleted because it is frozen.'),
            ]);
        }

        $this->assertHasNoBlockingDocuments($invoice->hasBlockingPayment());

        if ($invoice->status?->status === StatusLifecycle::Completed) {
            throw ValidationException::withMessages([
                'status_id' => __('The record cannot be deleted because it has a completed document.'),
            ]);
        }

        DB::transaction(function () use ($invoice, $actor, $reason): void {
            $this->logs->record(
                $invoice->sale_id,
                __('Invoice :invoice deleted', ['invoice' => $invoice->slug]),
                $actor,
                $reason
            );
            $invoice->update(['deleted_reason' => $reason]);
            $invoice->delete();
        });
    }

    public function storeAttachment(Invoice $invoice, UploadedFile $file, User $actor): InvoiceAttachment
    {
        // Hashed filename: two CFDIs uploaded with the same client name must not overwrite each other.
        $path = Storage::disk('public')->putFile("invoices/{$invoice->id}", $file);

        return InvoiceAttachment::query()->create([
            'invoice_id' => $invoice->id,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'created_by' => $actor->id,
        ]);
    }

    private function resolvePaidAt(Invoice $invoice, Status $status): ?Carbon
    {
        if ($status->status !== StatusLifecycle::Completed) {
            return null;
        }

        return $invoice->paid_at ?? now();
    }

    private function acceptQuote(Quote $quote, Invoice $invoice, User $actor): void
    {
        $this->logs->record(
            $invoice->sale_id,
            __('Invoice :invoice generated from quote :quote', ['invoice' => $invoice->slug, 'quote' => $quote->slug]),
            $actor
        );
        $this->quotes->accept($quote, $actor);

        $opportunity = $invoice->sale->opportunity;

        if ($opportunity !== null) {
            $this->opportunities->markAsWon($opportunity, $actor);
        }

        $this->contacts->markAsClient($invoice->contact, $actor);
    }

    private function resolveStatus(int $statusId): Status
    {
        $status = Status::query()->findOrFail($statusId);

        if ($status->type !== StatusType::Invoice) {
            throw ValidationException::withMessages([
                'status_id' => __('The selected status is invalid for an invoice.'),
            ]);
        }

        return $status;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function normalizeItems(array $items): array
    {
        return array_map(function (array $item): array {
            $product = Product::query()->with('taxes')->findOrFail($item['product_id']);

            return [
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'] ?? $product->price_unit,
                'discount' => $item['discount'] ?? 0,
                'discount_type' => $item['discount_type'] ?? DiscountType::Fixed->value,
                'taxes' => $product->taxes->map(fn ($tax) => ['rate' => $tax->rate, 'type' => $tax->type])->all(),
            ];
        }, $items);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<array<string, mixed>>  $calculated
     */
    private function persistItems(Invoice $invoice, array $items, array $calculated): void
    {
        foreach ($items as $index => $item) {
            $product = Product::query()->with('taxes')->findOrFail($item['product_id']);
            $line = $calculated[$index];

            $invoiceItem = InvoiceItem::query()->create([
                'invoice_id' => $invoice->id,
                'product_id' => $product->id,
                'position' => $item['position'] ?? ($index + 1),
                'description' => $item['description'] ?? $product->description,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'] ?? $product->price_unit,
                'discount' => $item['discount'] ?? 0,
                'discount_type' => $item['discount_type'] ?? DiscountType::Fixed->value,
                'subtotal' => $line['subtotal'],
                'tax' => $line['tax'],
                'total' => $line['total'],
            ]);

            foreach ($product->taxes as $taxIndex => $tax) {
                $taxLine = $line['taxes'][$taxIndex] ?? null;

                if ($taxLine === null) {
                    continue;
                }

                InvoiceItemTax::query()->create([
                    'invoice_item_id' => $invoiceItem->id,
                    'tax_id' => $tax->id,
                    'base_amount' => $taxLine['base_amount'],
                    'rate' => $taxLine['rate'],
                    'tax_amount' => $taxLine['tax_amount'],
                ]);
            }
        }
    }
}
