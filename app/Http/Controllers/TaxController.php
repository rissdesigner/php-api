<?php

namespace App\Http\Controllers;

use App\Http\Requests\TaxCatalogIndexRequest;
use App\Http\Requests\TaxIndexRequest;
use App\Http\Requests\TaxStoreRequest;
use App\Http\Requests\TaxUpdateRequest;
use App\Http\Resources\TaxCatalogResource;
use App\Http\Resources\TaxResource;
use App\Models\Tax;
use App\Services\TaxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TaxController extends Controller
{
    public function __construct(private TaxService $taxes) {}

    public function catalog(TaxCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return TaxCatalogResource::collection(
            Tax::query()
                ->applyFilters($request->filters())
                ->orderBy('name')
                ->get()
        );
    }

    public function index(TaxIndexRequest $request): AnonymousResourceCollection
    {
        return TaxResource::collection(
            Tax::query()
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Tax $tax): TaxResource
    {
        return new TaxResource($tax);
    }

    public function store(TaxStoreRequest $request): JsonResponse
    {
        $tax = $this->taxes->store($request->validated());

        return (new TaxResource($tax))
            ->response()
            ->setStatusCode(201);
    }

    public function update(TaxUpdateRequest $request, Tax $tax): TaxResource
    {
        $tax = $this->taxes->update($tax, $request->validated());

        return new TaxResource($tax);
    }

    public function destroy(Tax $tax): JsonResponse
    {
        $this->taxes->destroy($tax);

        return response()->json(['message' => __('Deleted.')]);
    }
}
