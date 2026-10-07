<?php

namespace App\Http\Requests;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\Status;
use Illuminate\Validation\Rule;

trait InvoicePayloadRules
{
    use DocumentItemPayloadRules, ValidatesDocumentItemPricing;

    /**
     * @return array<string, mixed>
     */
    protected function invoiceFieldRules(bool $creating): array
    {
        return array_merge([
            'contact_id' => [$creating ? 'required' : 'prohibited', 'integer', Rule::exists(Contact::class, 'id')],
            'sale_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Sale::class, 'id')],
            'quote_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Quote::class, 'id')],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:invoice_date'],
            'status_id' => ['required', 'integer', Rule::exists(Status::class, 'id')],
            'currency_id' => ['required', 'integer', Rule::exists(Currency::class, 'id')],
        ], $this->documentDiscountRules(), $this->documentItemRules());
    }

    protected function discountNotAllowedMessage(): string
    {
        return __('You are not allowed to apply discounts on an invoice.');
    }
}
