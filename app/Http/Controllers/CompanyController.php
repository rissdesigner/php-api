<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompanyCatalogIndexRequest;
use App\Http\Requests\CompanyImageStoreRequest;
use App\Http\Requests\CompanyIndexRequest;
use App\Http\Requests\CompanyStoreRequest;
use App\Http\Requests\CompanyUpdateRequest;
use App\Http\Resources\CompanyCatalogResource;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use App\Services\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CompanyController extends Controller
{
    public function __construct(private CompanyService $companies) {}

    public function catalog(CompanyCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return CompanyCatalogResource::collection(
            Company::query()
                ->applyFilters($request->filters())
                ->orderBy('name')
                ->get(['id', 'slug', 'name'])
        );
    }

    public function index(CompanyIndexRequest $request): AnonymousResourceCollection
    {
        return CompanyResource::collection(
            Company::query()
                ->with('contactBusiness')
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Company $company): CompanyResource
    {
        return new CompanyResource($this->loadDetail($company));
    }

    public function store(CompanyStoreRequest $request): JsonResponse
    {
        $company = $this->companies->store($request->validated(), $request->user());

        return (new CompanyResource($this->loadDetail($company)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(CompanyUpdateRequest $request, Company $company): CompanyResource
    {
        $company = $this->companies->update($company, $request->validated(), $request->user());

        return new CompanyResource($this->loadDetail($company));
    }

    public function destroy(Company $company): JsonResponse
    {
        $this->companies->destroy($company);

        return response()->json(['message' => __('Deleted.')]);
    }

    public function storeImage(CompanyImageStoreRequest $request, Company $company): CompanyResource
    {
        $company = $this->companies->storeImage($company, $request->file('image'));

        return new CompanyResource($this->loadDetail($company));
    }

    public function destroyImage(Company $company): CompanyResource
    {
        return new CompanyResource($this->loadDetail($this->companies->deleteImage($company)));
    }

    private function loadDetail(Company $company): Company
    {
        return $company->load(['contactBusiness', 'address.country', 'address.state']);
    }
}
