<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactOriginCatalogIndexRequest;
use App\Http\Requests\ContactOriginIndexRequest;
use App\Http\Requests\ContactOriginStoreRequest;
use App\Http\Requests\ContactOriginUpdateRequest;
use App\Http\Resources\ContactOriginResource;
use App\Models\ContactOrigin;
use App\Services\ContactOriginService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactOriginController extends Controller
{
    public function __construct(private ContactOriginService $contactOrigins) {}

    public function catalog(ContactOriginCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return ContactOriginResource::collection(
            ContactOrigin::query()
                ->applyFilters($request->filters())
                ->orderBy('name')
                ->get()
        );
    }

    public function index(ContactOriginIndexRequest $request): AnonymousResourceCollection
    {
        return ContactOriginResource::collection(
            ContactOrigin::query()
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(ContactOrigin $contactOrigin): ContactOriginResource
    {
        return new ContactOriginResource($contactOrigin);
    }

    public function store(ContactOriginStoreRequest $request): JsonResponse
    {
        $contactOrigin = $this->contactOrigins->store($request->validated());

        return (new ContactOriginResource($contactOrigin))
            ->response()
            ->setStatusCode(201);
    }

    public function update(ContactOriginUpdateRequest $request, ContactOrigin $contactOrigin): ContactOriginResource
    {
        $contactOrigin = $this->contactOrigins->update($contactOrigin, $request->validated());

        return new ContactOriginResource($contactOrigin);
    }

    public function destroy(ContactOrigin $contactOrigin): JsonResponse
    {
        $this->contactOrigins->destroy($contactOrigin);

        return response()->json(['message' => __('Deleted.')]);
    }
}
