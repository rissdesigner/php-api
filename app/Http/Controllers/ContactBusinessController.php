<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactBusinessCatalogIndexRequest;
use App\Http\Requests\ContactBusinessIndexRequest;
use App\Http\Requests\ContactBusinessStoreRequest;
use App\Http\Requests\ContactBusinessUpdateRequest;
use App\Http\Resources\ContactBusinessResource;
use App\Models\ContactBusiness;
use App\Services\ContactBusinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactBusinessController extends Controller
{
    public function __construct(private ContactBusinessService $contactBusinesses) {}

    public function catalog(ContactBusinessCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return ContactBusinessResource::collection(
            ContactBusiness::query()
                ->applyFilters($request->filters())
                ->orderBy('name')
                ->get()
        );
    }

    public function index(ContactBusinessIndexRequest $request): AnonymousResourceCollection
    {
        return ContactBusinessResource::collection(
            ContactBusiness::query()
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(ContactBusiness $contactBusiness): ContactBusinessResource
    {
        return new ContactBusinessResource($contactBusiness);
    }

    public function store(ContactBusinessStoreRequest $request): JsonResponse
    {
        $contactBusiness = $this->contactBusinesses->store($request->validated());

        return (new ContactBusinessResource($contactBusiness))
            ->response()
            ->setStatusCode(201);
    }

    public function update(ContactBusinessUpdateRequest $request, ContactBusiness $contactBusiness): ContactBusinessResource
    {
        $contactBusiness = $this->contactBusinesses->update($contactBusiness, $request->validated());

        return new ContactBusinessResource($contactBusiness);
    }

    public function destroy(ContactBusiness $contactBusiness): JsonResponse
    {
        $this->contactBusinesses->destroy($contactBusiness);

        return response()->json(['message' => __('Deleted.')]);
    }
}
