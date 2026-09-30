<?php

namespace App\Http\Requests;

use App\Enums\DiscountType;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\Status;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait QuotePayloadRules
{
    use DocumentItemPayloadRules;

    /** @var array<string, bool> */
    private array $quotePermissionCache = [];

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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateHeaderDiscount($validator);
            $this->validateQuoteItems($validator);
        });
    }

    private function validateHeaderDiscount(Validator $validator): void
    {
        $discount = $this->input('discount', 0);

        if (! is_numeric($discount) || bccomp((string) $discount, '0', 2) <= 0) {
            return;
        }

        if ($this->userCan('QUOTE_APPLY_DISCOUNT')) {
            return;
        }

        $validator->errors()->add(
            'discount',
            __('You are not allowed to apply discounts on a quote.')
        );
    }

    private function userCan(string $slug): bool
    {
        if (array_key_exists($slug, $this->quotePermissionCache)) {
            return $this->quotePermissionCache[$slug];
        }

        $user = $this->user();

        return $this->quotePermissionCache[$slug] = $user instanceof User && $user->hasPermission($slug);
    }

    private function validateQuoteItems(Validator $validator): void
    {
        $items = $this->input('items', []);

        if (! is_array($items)) {
            return;
        }

        $productIds = collect($items)->pluck('product_id')->filter()->unique()->all();
        $products = $productIds === []
            ? collect()
            : Product::query()->whereIn('id', $productIds)->get()->keyBy('id');

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $product = $products->get($item['product_id'] ?? null);

            if ($product === null) {
                continue;
            }

            $this->validateQuoteItem($validator, (int) $index, $item, $product);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function validateQuoteItem(Validator $validator, int $index, array $item, Product $product): void
    {
        $unitPrice = array_key_exists('unit_price', $item) && is_numeric($item['unit_price'])
            ? (string) $item['unit_price']
            : (string) $product->price_unit;

        if (! $this->userCan('QUOTE_EDIT_PRICE')
            && array_key_exists('unit_price', $item)
            && is_numeric($item['unit_price'])
            && bccomp($unitPrice, (string) $product->price_unit, 2) !== 0) {
            $validator->errors()->add(
                "items.{$index}.unit_price",
                __('You are not allowed to change the product price.')
            );
        }

        if (array_key_exists('unit_price', $item) && is_numeric($item['unit_price'])
            && bccomp($unitPrice, (string) $product->price_unit, 2) < 0) {
            $validator->errors()->add(
                "items.{$index}.unit_price",
                __('The unit price must be at least the catalog price.')
            );
        }

        if (! is_numeric($item['discount'] ?? 0) || ! is_numeric($item['quantity'] ?? null)) {
            return;
        }

        $discount = (string) ($item['discount'] ?? 0);
        $discountType = $item['discount_type'] ?? DiscountType::Fixed->value;

        if (bccomp($discount, '0', 2) <= 0) {
            return;
        }

        if (! $this->userCan('QUOTE_APPLY_DISCOUNT')) {
            $validator->errors()->add(
                "items.{$index}.discount",
                __('You are not allowed to apply discounts on a quote.')
            );
        }

        if ($discountType === DiscountType::Percentage->value && bccomp($discount, '100', 2) >= 0) {
            $validator->errors()->add(
                "items.{$index}.discount",
                __('The percentage discount must be less than 100.')
            );
        }

        $lineAmount = bcmul((string) $item['quantity'], $unitPrice, 2);

        if ($discountType === DiscountType::Fixed->value && bccomp($discount, $lineAmount, 2) >= 0) {
            $validator->errors()->add(
                "items.{$index}.discount",
                __('The discount must be less than the line amount.')
            );
        }
    }
}
