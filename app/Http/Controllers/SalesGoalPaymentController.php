<?php

namespace App\Http\Controllers;

use App\Enums\SalesMetric;
use App\Http\Requests\SalesGoalCloseRequest;
use App\Http\Requests\SalesGoalPaymentIndexRequest;
use App\Http\Resources\SalesGoalPaymentResource;
use App\Models\SalesGoal;
use App\Models\SalesGoalPayment;
use App\Models\SalesGoalPaymentItem;
use App\Services\SalesGoalClosingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;

class SalesGoalPaymentController extends Controller
{
    public function __construct(private SalesGoalClosingService $closings) {}

    public function index(SalesGoalPaymentIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->filters();

        if (! $request->user()->hasPermission(SalesGoal::VIEW_ALL_PERMISSION)) {
            $filters['user_id'] = $request->user()->id;
        }

        return SalesGoalPaymentResource::collection(
            SalesGoalPayment::query()
                ->with(['user:id,name,login', 'createdBy:id,name,login'])
                ->applyFilters($filters)
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Request $request, SalesGoalPayment $salesGoalPayment): SalesGoalPaymentResource
    {
        abort_if(
            $salesGoalPayment->user_id !== $request->user()->id
                && ! $request->user()->hasPermission(SalesGoal::VIEW_ALL_PERMISSION),
            403,
            __('This action is unauthorized.')
        );

        return new SalesGoalPaymentResource($this->loadStatement($salesGoalPayment));
    }

    public function store(SalesGoalCloseRequest $request): JsonResponse
    {
        $payment = $this->closings->close($request->integer('user_id'), $request->period(), $request->user());

        return (new SalesGoalPaymentResource($this->loadStatement($payment)))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(SalesGoalPayment $salesGoalPayment): JsonResponse
    {
        $this->closings->destroy($salesGoalPayment);

        return response()->json(['message' => __('Deleted.')]);
    }

    private function loadStatement(SalesGoalPayment $payment): SalesGoalPayment
    {
        $payment->load(['user:id,name,login', 'createdBy:id,name,login', 'items']);

        $payment->items
            ->groupBy(fn (SalesGoalPaymentItem $item): string => $item->metric->value)
            ->each(function (Collection $items, string $metric): void {
                $records = SalesMetric::from($metric)->modelClass()::withTrashed()
                    ->whereIn('id', $items->pluck('item_id'))
                    ->get()
                    ->keyBy('id');

                $items->each(fn (SalesGoalPaymentItem $item) => $item->setRelation('record', $records->get($item->item_id)));
            });

        return $payment;
    }
}
