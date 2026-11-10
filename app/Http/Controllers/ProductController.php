<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductCatalogIndexRequest;
use App\Http\Requests\ProductIndexRequest;
use App\Http\Requests\ProductStoreRequest;
use App\Http\Requests\ProductUpdateRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(private ProductService $products) {}

    public function catalog(ProductCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return ProductResource::collection(
            Product::query()
                ->with(['currency', 'taxes', 'tags'])
                ->applyFilters($request->filters())
                ->orderBy('name')
                ->get()
        );
    }

    public function index(ProductIndexRequest $request): AnonymousResourceCollection
    {
        return ProductResource::collection(
            Product::query()
                ->with(['currency', 'taxes', 'tags'])
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($this->loadDetail($product));
    }

    public function store(ProductStoreRequest $request): JsonResponse
    {
        $product = $this->products->store($request->validated(), $request->user());

        return (new ProductResource($this->loadDetail($product)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(ProductUpdateRequest $request, Product $product): ProductResource
    {
        $product = $this->products->update($product, $request->validated(), $request->user());

        return new ProductResource($this->loadDetail($product));
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->products->destroy($product);

        return response()->json(['message' => __('Deleted.')]);
    }

    private function loadDetail(Product $product): Product
    {
        $product->load(['currency', 'taxes', 'tags']);

        return $product;
    }
}
