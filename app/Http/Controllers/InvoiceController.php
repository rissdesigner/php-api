<?php

namespace App\Http\Controllers;

use App\Http\Requests\DestroyRequest;
use App\Http\Requests\InvoiceAttachmentStoreRequest;
use App\Http\Requests\InvoiceIndexRequest;
use App\Http\Requests\InvoiceStatusUpdateRequest;
use App\Http\Requests\InvoiceStoreRequest;
use App\Http\Requests\InvoiceUpdateRequest;
use App\Http\Resources\InvoiceDetailResource;
use App\Http\Resources\InvoiceListResource;
use App\Models\Invoice;
use App\Models\InvoiceAttachment;
use App\Services\DocumentPdfService;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    public function __construct(
        private InvoiceService $invoices,
        private DocumentPdfService $documents,
    ) {}

    public function index(InvoiceIndexRequest $request): AnonymousResourceCollection
    {
        return InvoiceListResource::collection(
            Invoice::query()
                ->visibleTo($request->user())
                ->with([
                    'sale:id,slug,user_id',
                    'sale.user:id,name,login',
                    'contact:id,name',
                    'quote:id,slug',
                    'createdBy:id,name,login',
                    'status',
                    'currency',
                ])
                ->withPaidAmount()
                ->withLockFlags()
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Request $request, Invoice $invoice): InvoiceDetailResource
    {
        abort_unless($invoice->isVisibleTo($request->user()), 404);

        return new InvoiceDetailResource($this->loadDetail($invoice));
    }

    public function pdf(Request $request, Invoice $invoice): Response
    {
        abort_unless($invoice->isVisibleTo($request->user()), 404);

        $data = $this->documents->invoiceData($invoice);

        return $this->documents->render($data, "documents/invoices/{$invoice->slug}.pdf");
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
        $invoice = $this->invoices->update($invoice, $request->validated(), $request->user());

        return new InvoiceDetailResource($this->loadDetail($invoice));
    }

    public function updateStatus(InvoiceStatusUpdateRequest $request, Invoice $invoice): InvoiceDetailResource
    {
        $invoice = $this->invoices->updateStatus($invoice, (int) $request->validated('status_id'), $request->user());

        return new InvoiceDetailResource($this->loadDetail($invoice));
    }

    public function destroy(DestroyRequest $request, Invoice $invoice): JsonResponse
    {
        $this->invoices->destroy($invoice, $request->user(), $request->validated('reason'));

        return response()->json(['message' => __('Deleted.')]);
    }

    public function storeAttachment(InvoiceAttachmentStoreRequest $request, Invoice $invoice): InvoiceDetailResource
    {
        $this->invoices->storeAttachment($invoice, $request->file('file'), $request->user());

        return new InvoiceDetailResource($this->loadDetail($invoice));
    }

    public function destroyAttachment(Invoice $invoice, InvoiceAttachment $attachment): InvoiceDetailResource
    {
        abort_if($attachment->invoice_id !== $invoice->id, 404);

        $attachment->delete();

        return new InvoiceDetailResource($this->loadDetail($invoice));
    }

    private function loadDetail(Invoice $invoice): Invoice
    {
        $invoice->load([
            'sale:id,slug,user_id',
            'sale.user:id,name,login',
            'sale.opportunity:id,sale_id,slug',
            'contact',
            'status',
            'currency',
            'quote.sale:id,slug',
            'createdBy:id,name,login',
            'items.product',
            'items.taxes.tax',
            'attachments.createdBy:id,name,login',
            'payments' => fn ($query) => $query->orderByDesc('payment_date')->orderByDesc('id'),
            'payments.status',
            'payments.currency',
            'payments.paymentMethod',
            'payments.createdBy:id,name,login',
        ]);

        return $invoice;
    }
}
