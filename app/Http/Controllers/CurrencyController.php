<?php

namespace App\Http\Controllers;

use App\Http\Requests\CurrencyCatalogIndexRequest;
use App\Http\Requests\CurrencyIndexRequest;
use App\Http\Requests\CurrencyStoreRequest;
use App\Http\Requests\CurrencyUpdateRequest;
use App\Http\Resources\CurrencyResource;
use App\Models\Currency;
use App\Services\CurrencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CurrencyController extends Controller
{
    public function __construct(private CurrencyService $currencies) {}

    public function catalog(CurrencyCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return CurrencyResource::collection(
            Currency::query()
                ->applyFilters($request->filters())
                ->orderBy('name')
                ->get()
        );
    }

    public function index(CurrencyIndexRequest $request): AnonymousResourceCollection
    {
        return CurrencyResource::collection(
            Currency::query()
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Currency $currency): CurrencyResource
    {
        return new CurrencyResource($currency);
    }

    public function store(CurrencyStoreRequest $request): JsonResponse
    {
        $currency = $this->currencies->store($request->validated());

        return (new CurrencyResource($currency))
            ->response()
            ->setStatusCode(201);
    }

    public function update(CurrencyUpdateRequest $request, Currency $currency): CurrencyResource
    {
        $currency = $this->currencies->update($currency, $request->validated());

        return new CurrencyResource($currency);
    }

    public function destroy(Currency $currency): JsonResponse
    {
        $this->currencies->destroy($currency);

        return response()->json(['message' => __('Deleted.')]);
    }
}
