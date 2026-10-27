<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalesGoalCloseRequest;
use App\Http\Requests\SalesGoalPaymentIndexRequest;
use App\Http\Resources\SalesGoalPaymentResource;
use App\Models\SalesGoalPayment;
use App\Services\SalesGoalClosingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalesGoalPaymentController extends Controller
{
    public function __construct(private SalesGoalClosingService $closings) {}

    public function index(SalesGoalPaymentIndexRequest $request): AnonymousResourceCollection
    {
        return SalesGoalPaymentResource::collection(
            SalesGoalPayment::query()
                ->with('createdBy:id,name,login')
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(SalesGoalPayment $salesGoalPayment): SalesGoalPaymentResource
    {
        return new SalesGoalPaymentResource($this->loadStatements($salesGoalPayment));
    }

    public function store(SalesGoalCloseRequest $request): JsonResponse
    {
        $payment = $this->closings->close($request->period(), $request->user());

        return (new SalesGoalPaymentResource($this->loadStatements($payment)))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(SalesGoalPayment $salesGoalPayment): JsonResponse
    {
        $this->closings->destroy($salesGoalPayment);

        return response()->json(['message' => __('Deleted.')]);
    }

    private function loadStatements(SalesGoalPayment $payment): SalesGoalPayment
    {
        return $payment->load([
            'createdBy:id,name,login',
            'users.salesGoal.user:id,name,login',
            'users.salesGoalPayment:id,slug',
            'users.metrics',
        ]);
    }
}
