<?php

namespace App\Http\Controllers;

use App\Http\Requests\CountryCatalogIndexRequest;
use App\Http\Requests\CountryIndexRequest;
use App\Http\Requests\CountryStoreRequest;
use App\Http\Requests\CountryUpdateRequest;
use App\Http\Resources\CountryResource;
use App\Models\Country;
use App\Services\CountryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CountryController extends Controller
{
    public function __construct(private CountryService $countries) {}

    public function catalog(CountryCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return CountryResource::collection(
            Country::query()
                ->applyFilters($request->filters())
                ->orderBy('name')
                ->get()
        );
    }

    public function index(CountryIndexRequest $request): AnonymousResourceCollection
    {
        return CountryResource::collection(
            Country::query()
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Country $country): CountryResource
    {
        return new CountryResource($country);
    }

    public function store(CountryStoreRequest $request): JsonResponse
    {
        $country = $this->countries->store($request->validated());

        return (new CountryResource($country))
            ->response()
            ->setStatusCode(201);
    }

    public function update(CountryUpdateRequest $request, Country $country): CountryResource
    {
        $country = $this->countries->update($country, $request->validated());

        return new CountryResource($country);
    }

    public function destroy(Country $country): JsonResponse
    {
        $this->countries->destroy($country);

        return response()->json(['message' => __('Deleted.')]);
    }
}
