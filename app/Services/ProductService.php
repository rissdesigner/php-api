<?php

namespace App\Services;

use App\Enums\TagType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProductService
{
    public function __construct(private OpportunityService $opportunities) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, User $actor): Product
    {
        return DB::transaction(function () use ($data, $actor): Product {
            $product = Product::query()->create($this->attributes($data));
            $this->syncRelations($product, $data, $actor);

            return $product;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data, User $actor): Product
    {
        return DB::transaction(function () use ($product, $data, $actor): Product {
            $product->fill($this->attributes($data));
            $product->save();
            $this->syncRelations($product, $data, $actor);

            return $product;
        });
    }

    public function destroy(Product $product): void
    {
        $product->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return collect($data)->only([
            'type',
            'name',
            'slug',
            'description',
            'currency_id',
            'price_unit',
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncRelations(Product $product, array $data, User $actor): void
    {
        if (array_key_exists('tags', $data)) {
            $this->opportunities->syncTags($product, $data['tags'], $actor, TagType::Product);
        }

        if (array_key_exists('tax_ids', $data)) {
            $product->taxes()->sync($data['tax_ids']);
        }
    }
}
