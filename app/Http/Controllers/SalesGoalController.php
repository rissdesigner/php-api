<?php

namespace App\Http\Controllers;

use App\Enums\SalesMetric;
use App\Http\Requests\SalesGoalComplianceRequest;
use App\Http\Requests\SalesGoalIndexRequest;
use App\Http\Requests\SalesGoalStoreRequest;
use App\Http\Requests\SalesGoalSummaryRequest;
use App\Http\Requests\SalesGoalUpdateRequest;
use App\Http\Resources\SalesGoalComplianceResource;
use App\Http\Resources\SalesGoalResource;
use App\Http\Resources\SalesGoalSummaryResource;
use App\Http\Resources\SalesMetricResource;
use App\Models\SalesGoal;
use App\Services\SalesGoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalesGoalController extends Controller
{
    public function __construct(private SalesGoalService $goals) {}

    public function index(SalesGoalIndexRequest $request): AnonymousResourceCollection
    {
        return SalesGoalResource::collection(
            SalesGoal::query()
                ->with($this->relations())
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(SalesGoal $salesGoal): SalesGoalResource
    {
        return new SalesGoalResource($salesGoal->load($this->relations()));
    }

    public function store(SalesGoalStoreRequest $request): JsonResponse
    {
        $goal = $this->goals->create($request->validated(), $request->user());

        return (new SalesGoalResource($goal->load($this->relations())))
            ->response()
            ->setStatusCode(201);
    }

    public function update(SalesGoalUpdateRequest $request, SalesGoal $salesGoal): SalesGoalResource
    {
        $goal = $this->goals->update($salesGoal, $request->validated(), $request->user());

        return new SalesGoalResource($goal->load($this->relations()));
    }

    public function destroy(SalesGoal $salesGoal): JsonResponse
    {
        $this->goals->destroy($salesGoal);

        return response()->json(['message' => __('Deleted.')]);
    }

    public function summary(SalesGoalSummaryRequest $request): SalesGoalSummaryResource
    {
        return new SalesGoalSummaryResource($this->goals->summary($request->period(), $request->userId()));
    }

    public function compliance(SalesGoalComplianceRequest $request): SalesGoalComplianceResource
    {
        $compliance = $this->goals->compliance($request->integer('user_id'), $request->period());

        abort_if($compliance === null, 404, __('There is no goal for this user and period.'));

        return new SalesGoalComplianceResource($compliance);
    }

    public function metrics(): AnonymousResourceCollection
    {
        return SalesMetricResource::collection(SalesMetric::cases());
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return ['user:id,name,login', 'metrics'];
    }
}
