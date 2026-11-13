<?php

namespace App\Http\Controllers;

use App\Http\Requests\DestroyRequest;
use App\Http\Requests\PaymentIndexRequest;
use App\Http\Requests\PaymentStatusUpdateRequest;
use App\Http\Requests\PaymentStoreRequest;
use App\Http\Requests\PaymentUpdateRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function index(PaymentIndexRequest $request): AnonymousResourceCollection
    {
        return PaymentResource::collection(
            Payment::query()
                ->visibleTo($request->user())
                ->with($this->relations())
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Request $request, Payment $payment): PaymentResource
    {
        abort_unless($payment->isVisibleTo($request->user()), 404);

        return new PaymentResource($payment->load($this->relations()));
    }

    public function store(PaymentStoreRequest $request): JsonResponse
    {
        $payment = $this->payments->create($request->validated(), $request->user());

        return (new PaymentResource($payment->load($this->relations())))
            ->response()
            ->setStatusCode(201);
    }

    public function update(PaymentUpdateRequest $request, Payment $payment): PaymentResource
    {
        $payment = $this->payments->update($payment, $request->validated(), $request->user());

        return new PaymentResource($payment->load($this->relations()));
    }

    public function updateStatus(PaymentStatusUpdateRequest $request, Payment $payment): PaymentResource
    {
        $payment = $this->payments->updateStatus($payment, (int) $request->validated('status_id'), $request->user());

        return new PaymentResource($payment->load($this->relations()));
    }

    public function destroy(DestroyRequest $request, Payment $payment): JsonResponse
    {
        $this->payments->destroy($payment, $request->user(), $request->validated('reason'));

        return response()->json(['message' => __('Deleted.')]);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function relations(): array
    {
        return [
            'contact:id,name',
            'sale:id,slug',
            'invoice' => fn ($query) => $query->withPaidAmount(),
            'invoice.currency',
            'status',
            'currency',
            'paymentMethod',
            'createdBy:id,name,login',
        ];
    }
}
