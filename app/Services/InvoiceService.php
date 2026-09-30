<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Enums\StatusType;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceItemTax;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\Status;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(
        private SaleService $sales,
        private SequenceService $sequences,
        private DocumentTotalsCalculator $totals,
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

            if (! empty($data['quote_id'])) {
                $quote = Quote::query()->findOrFail($data['quote_id']);

                if ($quote->sale_id !== $sale->id) {
                    throw ValidationException::withMessages([
                        'quote_id' => __('The quote does not belong to this sale.'),
                    ]);
                }
            }

            $itemsInput = $this->normalizeItems($data['items'] ?? []);
            $totals = $this->totals->calculate(
                $itemsInput,
                $data['discount'] ?? 0,
                $data['discount_type'] ?? DiscountType::Fixed->value,
            );

            $invoice = Invoice::query()->create([
                'slug' => $this->sequences->generateFolio('invoice'),
                'sale_id' => $sale->id,
                'contact_id' => $contact->id,
                'quote_id' => $data['quote_id'] ?? null,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'],
                'status_id' => $status->id,
                'currency_id' => $currency->id,
                'exchange_rate' => $currency->rate,
                'subtotal' => $totals['subtotal'],
                'discount' => $data['discount'] ?? 0,
                'discount_type' => $data['discount_type'] ?? DiscountType::Fixed->value,
                'tax' => $totals['tax'],
                'total' => $totals['total'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->persistItems($invoice, $data['items'] ?? [], $totals['items']);

            return $invoice->load('items.taxes');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data): Invoice {
            $status = $this->resolveStatus($data['status_id']);
            $currency = Currency::query()->findOrFail($data['currency_id']);
            $itemsInput = $this->normalizeItems($data['items']);
            $totals = $this->totals->calculate(
                $itemsInput,
                $data['discount'] ?? 0,
                $data['discount_type'] ?? DiscountType::Fixed->value,
            );

            $invoice->fill([
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'],
                'status_id' => $status->id,
                'currency_id' => $currency->id,
                'exchange_rate' => $currency->rate,
                'subtotal' => $totals['subtotal'],
                'discount' => $data['discount'] ?? 0,
                'discount_type' => $data['discount_type'] ?? DiscountType::Fixed->value,
                'tax' => $totals['tax'],
                'total' => $totals['total'],
                'notes' => $data['notes'] ?? null,
            ]);
            $invoice->save();

            $invoice->items()->each(function (InvoiceItem $item): void {
                $item->taxes()->delete();
                $item->delete();
            });

            $this->persistItems($invoice, $data['items'], $totals['items']);

            return $invoice->load('items.taxes');
        });
    }

    public function destroy(Invoice $invoice): void
    {
        $invoice->delete();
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
                'taxes' => $product->taxes->map(fn ($tax) => ['rate' => $tax->rate])->all(),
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
