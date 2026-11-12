<?php

namespace App\Http\Controllers;

use App\Http\Requests\StateCatalogIndexRequest;
use App\Http\Requests\StateIndexRequest;
use App\Http\Requests\StateStoreRequest;
use App\Http\Requests\StateUpdateRequest;
use App\Http\Resources\StateResource;
use App\Models\State;
use App\Services\StateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StateController extends Controller
{
    public function __construct(private StateService $states) {}

    public function catalog(StateCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return StateResource::collection(
            State::query()
                ->applyFilters($request->filters())
                ->orderBy('name')
                ->get()
        );
    }

    public function index(StateIndexRequest $request): AnonymousResourceCollection
    {
        return StateResource::collection(
            State::query()
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(State $state): StateResource
    {
        return new StateResource($state);
    }

    public function store(StateStoreRequest $request): JsonResponse
    {
        $state = $this->states->store($request->validated());

        return (new StateResource($state))
            ->response()
            ->setStatusCode(201);
    }

    public function update(StateUpdateRequest $request, State $state): StateResource
    {
        $state = $this->states->update($state, $request->validated());

        return new StateResource($state);
    }

    public function destroy(State $state): JsonResponse
    {
        $this->states->destroy($state);

        return response()->json(['message' => __('Deleted.')]);
    }
}
