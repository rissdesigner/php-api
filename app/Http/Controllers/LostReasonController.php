<?php

namespace App\Http\Controllers;

use App\Http\Requests\LostReasonCatalogIndexRequest;
use App\Http\Requests\LostReasonIndexRequest;
use App\Http\Requests\LostReasonStoreRequest;
use App\Http\Requests\LostReasonUpdateRequest;
use App\Http\Resources\LostReasonResource;
use App\Models\LostReason;
use App\Services\LostReasonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LostReasonController extends Controller
{
    public function __construct(private LostReasonService $lostReasons) {}

    public function catalog(LostReasonCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return LostReasonResource::collection(
            LostReason::query()
                ->applyFilters($request->filters())
                ->orderBy('name')
                ->get()
        );
    }

    public function index(LostReasonIndexRequest $request): AnonymousResourceCollection
    {
        return LostReasonResource::collection(
            LostReason::query()
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(LostReason $lostReason): LostReasonResource
    {
        return new LostReasonResource($lostReason);
    }

    public function store(LostReasonStoreRequest $request): JsonResponse
    {
        $lostReason = $this->lostReasons->store($request->validated());

        return (new LostReasonResource($lostReason))
            ->response()
            ->setStatusCode(201);
    }

    public function update(LostReasonUpdateRequest $request, LostReason $lostReason): LostReasonResource
    {
        $lostReason = $this->lostReasons->update($lostReason, $request->validated());

        return new LostReasonResource($lostReason);
    }

    public function destroy(LostReason $lostReason): JsonResponse
    {
        $this->lostReasons->destroy($lostReason);

        return response()->json(['message' => __('Deleted.')]);
    }
}
