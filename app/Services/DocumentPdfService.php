<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Enums\Language;
use App\Enums\StatusLifecycle;
use App\Enums\TaxType;
use App\Models\Address;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceItemTax;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\QuoteItemTax;
use App\Models\Tax;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use Symfony\Component\HttpFoundation\Response;

class DocumentPdfService
{
    use Localizable;

    public function quoteData(Quote $quote): array
    {
        $this->loadDocumentRelations($quote);
        $company = $this->resolveSellerCompany($quote);

        $locale = $this->documentLocale($quote);

        return $this->withLocale($locale, fn (): array => array_merge(
            $this->buildCommonDocumentData($quote, $company, $locale, __('Quoted for')),
            [
                'title' => __('Quote'),
                'meta' => [
                    ['label' => __('No.'), 'value' => $quote->slug],
                    ['label' => __('Date'), 'value' => $this->formatDate($quote->created_at, $locale)],
                    ['label' => __('Valid until'), 'value' => $this->formatDate($quote->expiration_date, $locale)],
                ],
                'badge' => null,
                'after_total' => [],
                'exchange_note' => null,
                'legal_note' => null,
            ]
        ));
    }

    public function invoiceData(Invoice $invoice): array
    {
        $invoice = Invoice::query()
            ->with([
                'sale.user.company.address.state',
                'sale.user.company.address.country',
                'contact.companyContact',
                'contact.mainPhone',
                'contact.mainAddress.state',
                'contact.mainAddress.country',
                'currency',
                'quote:id,slug',
                'status',
                'items.product',
                'items.taxes.tax' => fn ($query) => $query->withTrashed(),
            ])
            ->withPaidAmount()
            ->findOrFail($invoice->getKey());

        $company = $this->resolveSellerCompany($invoice);
        $locale = $this->documentLocale($invoice);
        $currencyCode = $invoice->currency?->slug ?? '';

        return $this->withLocale($locale, fn (): array => array_merge(
            $this->buildCommonDocumentData($invoice, $company, $locale, __('Billed to')),
            [
                'title' => __('Invoice'),
                'meta' => $this->invoiceMeta($invoice, $locale),
                'badge' => $this->invoiceBadge($invoice),
                'after_total' => $this->invoiceAfterTotalRows($invoice, $currencyCode),
                'exchange_note' => $this->invoiceExchangeNote($invoice),
                'legal_note' => __('This document is not a tax receipt (CFDI).'),
            ]
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function render(array $data, string $path): Response
    {
        $locale = $data['locale'] ?? app()->getLocale();

        return $this->withLocale($locale, function () use ($data, $path): Response {
            $pdf = Pdf::loadView('pdf.document', $data)
                ->setPaper('letter', 'portrait')
                ->setOption('defaultFont', 'DejaVu Sans')
                ->setOption('isRemoteEnabled', false);

            $output = $pdf->output();
            Storage::disk('local')->put($path, $output);

            return response($output, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.basename($path).'"',
            ]);
        });
    }

    private function loadDocumentRelations(Quote|Invoice $document): void
    {
        $document->loadMissing([
            'sale.user.company.address.state',
            'sale.user.company.address.country',
            'contact.companyContact',
            'contact.mainPhone',
            'contact.mainAddress.state',
            'contact.mainAddress.country',
            'currency',
            'items.product',
        ]);

        $document->load([
            'items.taxes.tax' => fn ($query) => $query->withTrashed(),
        ]);
    }

    private function resolveSellerCompany(Quote|Invoice $document): Company
    {
        $company = $document->sale?->user?->company;

        if ($document->sale_id === null || $document->sale?->user_id === null || $company === null) {
            abort(422, __('The sales representative has no company assigned.'));
        }

        return $company;
    }

    private function documentLocale(Quote|Invoice $document): string
    {
        return $document->contact?->language?->locale() ?? app()->getLocale();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCommonDocumentData(
        Quote|Invoice $document,
        Company $company,
        string $locale,
        string $recipientHeading,
    ): array {
        $saleUser = $document->sale?->user;
        $contact = $document->contact;
        $currencyCode = $document->currency?->slug ?? '';
        $items = $this->mapLineItems($document->items);
        $showDiscount = $items->contains(fn (array $row): bool => $row['discount_raw'] > 0);
        $taxRows = $this->groupedTaxRows($this->flattenItemTaxes($document->items), $locale, $currencyCode);
        $totals = $this->documentTotals($document, $currencyCode, $taxRows);
        $recipient = $this->recipientBlock($contact);
        $mainAddress = $contact?->mainAddress->first();

        return [
            'locale' => $locale,
            'folio' => $document->slug,
            'issuer' => [
                'logo' => $this->logoDataUri($company->image),
                'name' => $company->name,
                'legal_name' => $company->legal_name,
                'tax_id' => $company->tax_id,
                'contact_line' => $this->joinSegments([
                    $saleUser?->name,
                    $saleUser?->email ?: $company->email,
                    $company->phone,
                ]),
                'address_lines' => $this->addressLines($company->address),
            ],
            'recipient_heading' => $recipientHeading,
            'recipient' => array_merge($recipient, [
                'tax_id' => $contact?->tax_id,
                'contact_line' => $this->joinSegments([
                    $contact?->email,
                    $contact?->mainPhone?->phone,
                ]),
                'address_lines' => $this->addressLines($mainAddress),
            ]),
            'items' => $items->map(fn (array $row): array => [
                'name' => $row['name'],
                'description' => $row['description'],
                'quantity' => $row['quantity'],
                'unit_price' => $row['unit_price'],
                'discount' => $row['discount'],
                'amount' => $row['amount'],
            ])->all(),
            'show_discount' => $showDiscount,
            'columns' => [
                'description' => __('Description'),
                'qty' => __('Qty.'),
                'unit_price' => __('Unit price'),
                'discount' => __('Disc.'),
                'amount' => __('Amount'),
            ],
            'totals' => $totals['rows'],
            'grand_total' => $totals['grand'],
            'notes_heading' => __('Notes and terms'),
            'currency_note' => __('Prices in :currency.', ['currency' => $currencyCode]),
            'notes' => $document->notes,
            'bank' => $this->bankBlock($company),
            'bank_labels' => [
                'heading' => __('Bank details'),
                'account' => __('Account'),
                'clabe' => __('CLABE'),
            ],
        ];
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function invoiceMeta(Invoice $invoice, string $locale): array
    {
        $meta = [
            ['label' => __('No.'), 'value' => $invoice->slug],
            ['label' => __('Date'), 'value' => $this->formatDate($invoice->invoice_date, $locale)],
            ['label' => __('Due date'), 'value' => $this->formatDate($invoice->due_date, $locale)],
        ];

        if ($invoice->quote_id !== null && $invoice->quote) {
            $meta[] = ['label' => __('Quote ref.'), 'value' => $invoice->quote->slug];
        }

        return $meta;
    }

    /**
     * @return array{text: string, tone: string}|null
     */
    private function invoiceBadge(Invoice $invoice): ?array
    {
        $lifecycle = $invoice->status?->status;

        if ($lifecycle === StatusLifecycle::Cancel) {
            return ['text' => __('Cancelled'), 'tone' => 'cancel'];
        }

        if ($invoice->paid_at !== null) {
            return ['text' => __('Paid'), 'tone' => 'paid'];
        }

        if ($lifecycle === StatusLifecycle::Draft) {
            return ['text' => __('Draft'), 'tone' => 'draft'];
        }

        return null;
    }

    /**
     * @return list<array{label: string, amount: string}>
     */
    private function invoiceAfterTotalRows(Invoice $invoice, string $currencyCode): array
    {
        $paid = $invoice->paidAmount();

        if (bccomp($paid, '0', 2) <= 0) {
            return [];
        }

        return [
            [
                'label' => __('Amount paid'),
                'amount' => $this->formatMoneyWithCurrency($paid, $currencyCode),
            ],
            [
                'label' => __('Balance due'),
                'amount' => $this->formatMoneyWithCurrency($invoice->balance(), $currencyCode),
            ],
        ];
    }

    private function invoiceExchangeNote(Invoice $invoice): ?string
    {
        $slug = $invoice->currency?->slug;

        if ($slug === null || $slug === 'MXN') {
            return null;
        }

        return __('Exchange rate: :rate MXN.', [
            'rate' => $this->formatExchangeRate($invoice->exchange_rate),
        ]);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, QuoteItem>| \Illuminate\Database\Eloquent\Collection<int, InvoiceItem>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function mapLineItems($items): Collection
    {
        return $items->map(function ($item): array {
            $gross = bcmul((string) $item->quantity, (string) $item->unit_price, 2);
            $discountMoney = bcsub($gross, (string) $item->subtotal, 2);
            $discountLabel = null;

            if ((float) $discountMoney > 0) {
                $discountLabel = '$'.$this->formatMoney($discountMoney);
                if ($item->discount_type === DiscountType::Percentage && (float) $item->discount > 0) {
                    $discountLabel .= ' ('.$this->formatQuantity($item->discount).'%)';
                }
            }

            return [
                'name' => $item->product?->name ?? '',
                'description' => $item->description,
                'quantity' => $this->formatQuantity($item->quantity),
                'unit_price' => $this->formatMoney($item->unit_price),
                'discount' => $discountLabel,
                'discount_raw' => (float) $item->discount,
                'amount' => $this->formatMoney($gross),
            ];
        });
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, QuoteItem>| \Illuminate\Database\Eloquent\Collection<int, InvoiceItem>  $items
     * @return Collection<int, QuoteItemTax|InvoiceItemTax>
     */
    private function flattenItemTaxes($items): Collection
    {
        return $items->flatMap(fn ($item) => $item->taxes);
    }

    /**
     * @param  Collection<int, QuoteItemTax|InvoiceItemTax>  $itemTaxes
     * @return list<array{label: string, amount_raw: string, amount: string}>
     */
    private function groupedTaxRows(Collection $itemTaxes, string $locale, string $currencyCode): array
    {
        $language = $locale === 'es' ? Language::Spanish : Language::English;

        return $itemTaxes
            ->groupBy(fn ($row): string => $row->tax_id.'|'.$row->rate)
            ->map(function (Collection $group) use ($language, $currencyCode): array {
                $first = $group->first();
                /** @var Tax $tax */
                $tax = $first->tax;
                $label = $tax->localizedName($language);
                if ($tax->type === TaxType::Percentage) {
                    $label .= ' ('.$this->formatRate($first->rate).'%)';
                }
                $amount = '0';
                foreach ($group as $row) {
                    $amount = bcadd($amount, (string) $row->tax_amount, 2);
                }

                return [
                    'label' => $label,
                    'amount_raw' => $amount,
                    'amount' => $this->formatMoneyWithCurrency($amount, $currencyCode),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array{label: string, amount_raw: string, amount: string}>  $taxRows
     * @return array{rows: list<array{label: string, amount: string}>, grand: array{label: string, amount: string}}
     */
    private function documentTotals(Quote|Invoice $document, string $currencyCode, array $taxRows): array
    {
        $rows = [
            ['label' => __('Subtotal'), 'amount' => $this->formatMoneyWithCurrency((string) $document->subtotal, $currencyCode)],
        ];

        if ((float) $document->discount > 0) {
            $rows[] = [
                'label' => __('Discount'),
                'amount' => '-'.$this->formatMoneyWithCurrency((string) $document->discount, $currencyCode),
            ];
        }

        foreach ($taxRows as $taxRow) {
            $rows[] = ['label' => $taxRow['label'], 'amount' => $taxRow['amount']];
        }

        return [
            'rows' => $rows,
            'grand' => [
                'label' => __('Total'),
                'amount' => $this->formatMoneyWithCurrency((string) $document->total, $currencyCode),
            ],
        ];
    }

    /**
     * @return array{name: ?string, attention: ?string}
     */
    private function recipientBlock($contact): array
    {
        if ($contact === null) {
            return ['name' => null, 'attention' => null];
        }

        if ($contact->companyContact) {
            return [
                'name' => $contact->companyContact->name,
                'attention' => __('Attention: :name', ['name' => $contact->name]),
            ];
        }

        return ['name' => $contact->name, 'attention' => null];
    }

    /**
     * @return array{bank_name: ?string, account: ?string, clabe: ?string}|null
     */
    private function bankBlock(Company $company): ?array
    {
        if (! $company->bank_name && ! $company->bank_account && ! $company->bank_clabe) {
            return null;
        }

        return [
            'bank_name' => $company->bank_name,
            'account' => $company->bank_account,
            'clabe' => $company->bank_clabe,
        ];
    }

    private function logoDataUri(?string $path): ?string
    {
        if ($path === null || $path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension === 'webp') {
            return $this->webpToPngDataUri(Storage::disk('public')->path($path));
        }

        $mime = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => null,
        };

        if ($mime === null) {
            return null;
        }

        $contents = Storage::disk('public')->get($path);

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }

    private function webpToPngDataUri(string $absolutePath): ?string
    {
        if (! function_exists('imagecreatefromwebp')) {
            return null;
        }

        $image = @imagecreatefromwebp($absolutePath);
        if ($image === false) {
            return null;
        }

        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);

        if ($png === false || $png === '') {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /**
     * @return list<string>
     */
    private function addressLines(?Address $address): array
    {
        if ($address === null) {
            return [];
        }

        $lineOne = $this->joinSegments([$address->line_1, $address->line_2], ', ');
        $locality = $address->city ?: $address->municipality;
        $lineTwo = $this->joinSegments([
            $address->neighborhood,
            $locality,
            $address->state?->name,
            $address->zip_code,
            $address->country?->name,
        ], ', ');

        return array_values(array_filter([$lineOne, $lineTwo], fn (?string $line): bool => $line !== null && $line !== ''));
    }

    /**
     * @param  list<string|null>  $parts
     */
    private function joinSegments(array $parts, string $separator = ' · '): ?string
    {
        $filtered = array_values(array_filter($parts, fn ($part): bool => $part !== null && $part !== ''));

        if ($filtered === []) {
            return null;
        }

        return implode($separator, $filtered);
    }

    private function formatDate(Carbon|\DateTimeInterface|string|null $value, string $locale): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return Carbon::parse($value)->locale($locale)->isoFormat('L');
    }

    private function formatMoney(string|float $amount): string
    {
        return number_format((float) $amount, 2, '.', ',');
    }

    private function formatMoneyWithCurrency(string|float $amount, string $currencyCode): string
    {
        $formatted = $this->formatMoney($amount);
        if ($currencyCode === '') {
            return $formatted;
        }

        return $formatted.' '.$currencyCode;
    }

    private function formatQuantity(string|float $value): string
    {
        $formatted = number_format((float) $value, 2, '.', '');

        return rtrim(rtrim($formatted, '0'), '.');
    }

    private function formatRate(string|float $rate): string
    {
        return rtrim(rtrim(number_format((float) $rate, 4, '.', ''), '0'), '.');
    }

    private function formatExchangeRate(string|float|null $rate): string
    {
        if ($rate === null) {
            return '0';
        }

        return rtrim(rtrim(number_format((float) $rate, 4, '.', ''), '0'), '.');
    }
}
