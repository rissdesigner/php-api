<?php

namespace App\Http\Requests;

use App\Enums\ProductType;
use App\Models\Currency;
use App\Models\Product;
use App\Models\Tax;
use Illuminate\Validation\Rule;

trait ProductPayloadRules
{
    use NormalizesTagNames;

    /**
     * @return array<string, mixed>
     */
    protected function productFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';
        $product = $this->routeProduct();

        return [
            'type' => [$presence, Rule::enum(ProductType::class)],
            'name' => [$presence, 'string', 'max:255'],
            'slug' => array_merge(
                $creating ? ['required'] : ['sometimes'],
                ['string', 'max:255', Rule::unique('products', 'slug')->ignore($product)]
            ),
            'description' => ['sometimes', 'nullable', 'string'],
            'currency_id' => [$presence, 'integer', Rule::exists(Currency::class, 'id')],
            'price_unit' => [$presence, 'numeric', 'min:0'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['required', 'string', 'max:255'],
            'tax_ids' => ['sometimes', 'array'],
            'tax_ids.*' => ['integer', Rule::exists(Tax::class, 'id')->whereNull('deleted_at')],
        ];
    }

    protected function routeProduct(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }
}
