<?php

namespace App\Http\Requests;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\Status;
use App\Models\Tax;
use Illuminate\Validation\Rule;

trait QuotePayloadRules
{
    use DocumentItemPayloadRules, ValidatesDocumentItemPricing;

    /**
     * @return array<string, mixed>
     */
    protected function quoteFieldRules(bool $creating): array
    {
        return array_merge([
            'contact_id' => [$creating ? 'required' : 'prohibited', 'integer', Rule::exists(Contact::class, 'id')],
            'sale_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Sale::class, 'id')],
            'parent_quote_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Quote::class, 'id')],
            'expiration_date' => ['required', 'date'],
            'status_id' => ['required', 'integer', Rule::exists(Status::class, 'id')],
            'currency_id' => ['required', 'integer', Rule::exists(Currency::class, 'id')],
        ], $this->documentDiscountRules(), $this->documentItemRules(), $this->quoteItemRules());
    }

    /**
     * @return array<string, mixed>
     */
    protected function quoteItemRules(): array
    {
        return [
            'items.*.quantity' => ['required', 'numeric', 'min:1'],
            'items.*.tax_ids' => ['sometimes', 'array'],
            'items.*.tax_ids.*' => ['integer', Rule::exists(Tax::class, 'id')],
        ];
    }

    protected function discountNotAllowedMessage(): string
    {
        return __('You are not allowed to apply discounts on a quote.');
    }
}
