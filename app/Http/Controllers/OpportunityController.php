<?php

namespace App\Http\Controllers;

use App\Http\Requests\DestroyRequest;
use App\Http\Requests\OpportunityIndexRequest;
use App\Http\Requests\OpportunityStatusUpdateRequest;
use App\Http\Requests\OpportunityStoreRequest;
use App\Http\Requests\OpportunityUpdateRequest;
use App\Http\Resources\OpportunityDetailResource;
use App\Http\Resources\OpportunityListResource;
use App\Models\Opportunity;
use App\Services\OpportunityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OpportunityController extends Controller
{
    public function __construct(private OpportunityService $opportunities) {}

    public function index(OpportunityIndexRequest $request): AnonymousResourceCollection
    {
        return OpportunityListResource::collection(
            Opportunity::query()
                ->visibleTo($request->user())
                ->with([
                    'sale:id,slug,user_id',
                    'sale.user:id,name,login',
                    'contact:id,name',
                    'user:id,name,login',
                    'status',
                    'currency',
                ])
                ->withLockFlags()
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Request $request, Opportunity $opportunity): OpportunityDetailResource
    {
        abort_unless($opportunity->isVisibleTo($request->user()), 404);

        return new OpportunityDetailResource($this->loadDetail($opportunity));
    }

    public function store(OpportunityStoreRequest $request): JsonResponse
    {
        $opportunity = $this->opportunities->create($request->validated(), $request->user());

        return (new OpportunityDetailResource($this->loadDetail($opportunity)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(OpportunityUpdateRequest $request, Opportunity $opportunity): OpportunityDetailResource
    {
        $opportunity = $this->opportunities->update($opportunity, $request->validated(), $request->user());

        return new OpportunityDetailResource($this->loadDetail($opportunity));
    }

    public function updateStatus(
        OpportunityStatusUpdateRequest $request,
        Opportunity $opportunity
    ): OpportunityDetailResource {
        $opportunity = $this->opportunities->updateStatus(
            $opportunity,
            $request->validated(),
            $request->user()
        );

        return new OpportunityDetailResource($this->loadDetail($opportunity));
    }

    public function destroy(DestroyRequest $request, Opportunity $opportunity): JsonResponse
    {
        $this->opportunities->destroy($opportunity, $request->user(), $request->validated('reason'));

        return response()->json(['message' => __('Deleted.')]);
    }

    private function loadDetail(Opportunity $opportunity): Opportunity
    {
        $opportunity->load([
            'sale:id,slug,user_id',
            'sale.user:id,name,login',
            'contact',
            'user:id,name,login',
            'status',
            'currency',
            'lostReason',
            'createdBy:id,name,login',
            'tags',
        ]);

        return $opportunity;
    }
}
