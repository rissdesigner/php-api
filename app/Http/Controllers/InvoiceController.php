<?php

namespace App\Http\Controllers;

use App\Http\Requests\InvoiceIndexRequest;
use App\Http\Requests\InvoiceStoreRequest;
use App\Http\Requests\InvoiceUpdateRequest;
use App\Http\Resources\InvoiceDetailResource;
use App\Http\Resources\InvoiceListResource;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InvoiceController extends Controller
{
    public function __construct(private InvoiceService $invoices) {}

    public function index(InvoiceIndexRequest $request): AnonymousResourceCollection
    {
        return InvoiceListResource::collection(
            Invoice::query()
                ->with(['sale:id,slug', 'contact:id,name', 'status', 'currency'])
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Invoice $invoice): InvoiceDetailResource
    {
        return new InvoiceDetailResource($this->loadDetail($invoice));
    }

    public function store(InvoiceStoreRequest $request): JsonResponse
    {
        $invoice = $this->invoices->create($request->validated(), $request->user());

        return (new InvoiceDetailResource($this->loadDetail($invoice)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(InvoiceUpdateRequest $request, Invoice $invoice): InvoiceDetailResource
    {
        $invoice = $this->invoices->update($invoice, $request->validated());

        return new InvoiceDetailResource($this->loadDetail($invoice));
    }

    public function destroy(Request $request, Invoice $invoice): JsonResponse
    {
        $this->invoices->destroy($invoice);

        return response()->json(['message' => __('Deleted.')]);
    }

    private function loadDetail(Invoice $invoice): Invoice
    {
        $invoice->load([
            'sale:id,slug',
            'contact',
            'status',
            'currency',
            'quote.sale:id,slug',
            'createdBy:id,name,login',
            'items.product',
            'items.taxes.tax',
        ]);

        return $invoice;
    }
}
