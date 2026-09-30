<?php

namespace App\Http\Requests;

use App\Enums\DiscountType;
use App\Models\Product;
use Illuminate\Validation\Rule;

trait DocumentItemPayloadRules
{
    /**
     * @return array<string, mixed>
     */
    protected function documentItemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', Rule::exists(Product::class, 'id')],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['sometimes', 'numeric', 'min:0'],
            'items.*.discount' => ['sometimes', 'numeric', 'min:0'],
            'items.*.discount_type' => ['sometimes', Rule::enum(DiscountType::class)],
            'items.*.description' => ['sometimes', 'nullable', 'string'],
            'items.*.position' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function documentDiscountRules(): array
    {
        return [
            'discount' => ['sometimes', 'numeric', 'min:0'],
            'discount_type' => ['sometimes', Rule::enum(DiscountType::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
