<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\QuoteItemTax;
use App\Models\Sale;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuoteService
{
    public function __construct(
        private SaleService $sales,
        private SequenceService $sequences,
        private DocumentTotalsCalculator $totals,
        private SaleLogService $logs,
        private ExchangeRateService $exchangeRates,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Quote
    {
        return DB::transaction(function () use ($data, $actor): Quote {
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

            if (! empty($data['parent_quote_id'])) {
                $parent = Quote::query()->findOrFail($data['parent_quote_id']);

                if ($parent->sale_id !== $sale->id) {
                    throw ValidationException::withMessages([
                        'parent_quote_id' => __('The parent quote does not belong to this sale.'),
                    ]);
                }
            }

            $itemsInput = $this->normalizeItems($data['items'] ?? []);
            $totals = $this->totals->calculate(
                $itemsInput,
                $data['discount'] ?? 0,
                $data['discount_type'] ?? DiscountType::Fixed->value,
            );

            $quote = Quote::query()->create([
                'slug' => $this->sequences->generateFolio('quote'),
                'sale_id' => $sale->id,
                'contact_id' => $contact->id,
                'parent_quote_id' => $data['parent_quote_id'] ?? null,
                'expiration_date' => $data['expiration_date'],
                'status_id' => $status->id,
                'currency_id' => $currency->id,
                'exchange_rate' => $this->exchangeRates->rateFor($currency),
                'subtotal' => $totals['subtotal'],
                'discount' => $data['discount'] ?? 0,
                'discount_type' => $data['discount_type'] ?? DiscountType::Fixed->value,
                'tax' => $totals['tax'],
                'total' => $totals['total'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->persistItems($quote, $data['items'] ?? [], $totals['items']);
            $this->logOpportunityQuote($sale, $quote, $actor);

            return $quote->load('items.taxes');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Quote $quote, array $data, User $actor): Quote
    {
        return DB::transaction(function () use ($quote, $data, $actor): Quote {
            $previous = $quote->status;
            $status = $this->resolveStatus($data['status_id']);
            $statusChanged = (int) $quote->status_id !== $status->id;

            if ($statusChanged) {
                $this->assertStatusCanChange($quote, $previous);
            }

            $currency = Currency::query()->findOrFail($data['currency_id']);
            $itemsInput = $this->normalizeItems($data['items']);
            $totals = $this->totals->calculate(
                $itemsInput,
                $data['discount'] ?? 0,
                $data['discount_type'] ?? DiscountType::Fixed->value,
            );

            $quote->fill([
                'expiration_date' => $data['expiration_date'],
                'status_id' => $status->id,
                'currency_id' => $currency->id,
                'exchange_rate' => $this->exchangeRates->rateFor($currency),
                'subtotal' => $totals['subtotal'],
                'discount' => $data['discount'] ?? 0,
                'discount_type' => $data['discount_type'] ?? DiscountType::Fixed->value,
                'tax' => $totals['tax'],
                'total' => $totals['total'],
                'notes' => $data['notes'] ?? null,
            ]);
            $quote->save();

            $quote->items()->each(function (QuoteItem $item): void {
                $item->taxes()->delete();
                $item->delete();
            });

            $this->persistItems($quote, $data['items'], $totals['items']);

            if ($statusChanged) {
                $this->logs->recordStatusChange($quote->sale_id, $previous, $status, $actor);
            }

            return $quote->load('items.taxes');
        });
    }

    /**
     * Changes only the status: items, totals and exchange rate stay as they are.
     */
    public function updateStatus(Quote $quote, int $statusId, User $actor): Quote
    {
        return DB::transaction(function () use ($quote, $statusId, $actor): Quote {
            $previous = $quote->status;
            $status = $this->resolveStatus($statusId);

            if ((int) $quote->status_id === $status->id) {
                return $quote;
            }

            $this->assertStatusCanChange($quote, $previous);

            $quote->update(['status_id' => $status->id]);
            $this->logs->recordStatusChange($quote->sale_id, $previous, $status, $actor);

            return $quote;
        });
    }

    private function assertStatusCanChange(Quote $quote, ?Status $previous): void
    {
        if ($previous?->status === StatusLifecycle::Completed && $quote->hasBlockingInvoice()) {
            throw ValidationException::withMessages([
                'status_id' => __('The status cannot be changed while there is an active invoice.'),
            ]);
        }
    }

    public function destroy(Quote $quote, User $actor, string $reason): void
    {
        $completed = fn (Builder $status) => $status->lifecycle(StatusLifecycle::Completed);

        if ($quote->status()->lifecycle(StatusLifecycle::Completed)->exists()
            || $quote->invoices()->whereHas('status', $completed)->exists()) {
            throw ValidationException::withMessages([
                'status_id' => __('The record cannot be deleted because it has a completed document.'),
            ]);
        }

        DB::transaction(function () use ($quote, $actor, $reason): void {
            $this->logs->record(
                $quote->sale_id,
                __('Quote :quote deleted', ['quote' => $quote->slug]),
                $actor,
                $reason
            );
            $quote->update(['deleted_reason' => $reason]);
            $quote->delete();
        });
    }

    public function accept(Quote $quote, User $actor): void
    {
        $accepted = Status::query()->where('code', 'QT_ACCEPTED')->firstOrFail();

        if ((int) $quote->status_id === $accepted->id) {
            return;
        }

        $previous = $quote->status;
        $quote->update(['status_id' => $accepted->id]);
        $this->logs->recordStatusChange($quote->sale_id, $previous, $accepted, $actor);
    }

    public function cloneQuote(Quote $quote, User $actor): Quote
    {
        return DB::transaction(function () use ($quote, $actor): Quote {
            $quote->load('items.taxes');

            $copy = Quote::query()->create([
                'slug' => $this->sequences->generateFolio('quote'),
                'sale_id' => $quote->sale_id,
                'contact_id' => $quote->contact_id,
                'parent_quote_id' => $quote->id,
                'expiration_date' => $quote->expiration_date,
                'status_id' => $quote->status_id,
                'currency_id' => $quote->currency_id,
                'exchange_rate' => $quote->exchange_rate,
                'subtotal' => $quote->subtotal,
                'discount' => $quote->discount,
                'discount_type' => $quote->discount_type,
                'tax' => $quote->tax,
                'total' => $quote->total,
                'notes' => $quote->notes,
                'created_by' => $actor->id,
            ]);

            foreach ($quote->items as $item) {
                $copyItem = QuoteItem::query()->create([
                    'quote_id' => $copy->id,
                    'product_id' => $item->product_id,
                    'position' => $item->position,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'discount' => $item->discount,
                    'discount_type' => $item->discount_type,
                    'subtotal' => $item->subtotal,
                    'tax' => $item->tax,
                    'total' => $item->total,
                ]);

                foreach ($item->taxes as $tax) {
                    QuoteItemTax::query()->create([
                        'quote_item_id' => $copyItem->id,
                        'tax_id' => $tax->tax_id,
                        'base_amount' => $tax->base_amount,
                        'rate' => $tax->rate,
                        'tax_amount' => $tax->tax_amount,
                    ]);
                }
            }

            $this->logs->record(
                $copy->sale_id,
                __('Quote :quote cloned from quote :source', ['quote' => $copy->slug, 'source' => $quote->slug]),
                $actor
            );

            return $copy;
        });
    }

    private function logOpportunityQuote(Sale $sale, Quote $quote, User $actor): void
    {
        if ($sale->opportunity === null) {
            return;
        }

        $this->logs->record(
            $sale->id,
            __('Quote :quote added to opportunity :opportunity', [
                'quote' => $quote->slug,
                'opportunity' => $sale->opportunity->slug,
            ]),
            $actor
        );
    }

    private function resolveStatus(int $statusId): Status
    {
        $status = Status::query()->findOrFail($statusId);

        if ($status->type !== StatusType::Quote) {
            throw ValidationException::withMessages([
                'status_id' => __('The selected status is invalid for a quote.'),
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
                'taxes' => $this->resolveTaxes($item, $product)
                    ->map(fn (Tax $tax) => ['rate' => $tax->rate, 'type' => $tax->type])
                    ->all(),
            ];
        }, $items);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<array<string, mixed>>  $calculated
     */
    private function persistItems(Quote $quote, array $items, array $calculated): void
    {
        foreach ($items as $index => $item) {
            $product = Product::query()->with('taxes')->findOrFail($item['product_id']);
            $line = $calculated[$index];

            $quoteItem = QuoteItem::query()->create([
                'quote_id' => $quote->id,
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

            foreach ($this->resolveTaxes($item, $product) as $taxIndex => $tax) {
                $taxLine = $line['taxes'][$taxIndex] ?? null;

                if ($taxLine === null) {
                    continue;
                }

                QuoteItemTax::query()->create([
                    'quote_item_id' => $quoteItem->id,
                    'tax_id' => $tax->id,
                    'base_amount' => $taxLine['base_amount'],
                    'rate' => $taxLine['rate'],
                    'tax_amount' => $taxLine['tax_amount'],
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return Collection<int, Tax>
     */
    private function resolveTaxes(array $item, Product $product): Collection
    {
        if (! array_key_exists('tax_ids', $item)) {
            return $product->taxes->values();
        }

        $ids = array_values(array_unique(array_map(intval(...), $item['tax_ids'])));

        if ($ids === []) {
            return collect();
        }

        $taxes = Tax::query()->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)
            ->map(fn (int $id) => $taxes->get($id))
            ->filter()
            ->values();
    }
}
