<?php

namespace App\Http\Requests;

use App\Enums\DiscountType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Validation\Validator;

/**
 * Line price and discount rules shared by quotes and invoices; both gated by the QUOTE_* permissions.
 */
trait ValidatesDocumentItemPricing
{
    /** @var array<string, bool> */
    private array $pricingPermissionCache = [];

    abstract protected function discountNotAllowedMessage(): string;

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateHeaderDiscount($validator);
            $this->validateItemPricing($validator);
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
            $this->discountNotAllowedMessage()
        );
    }

    private function userCan(string $slug): bool
    {
        if (array_key_exists($slug, $this->pricingPermissionCache)) {
            return $this->pricingPermissionCache[$slug];
        }

        $user = $this->user();

        return $this->pricingPermissionCache[$slug] = $user instanceof User && $user->hasPermission($slug);
    }

    private function validateItemPricing(Validator $validator): void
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

            $this->validateItemLinePricing($validator, (int) $index, $item, $product);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function validateItemLinePricing(Validator $validator, int $index, array $item, Product $product): void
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
                $this->discountNotAllowedMessage()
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
