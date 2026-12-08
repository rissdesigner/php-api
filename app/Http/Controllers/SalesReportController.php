<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportPeriodRequest;
use App\Http\Requests\SalesReportInvoiceIndexRequest;
use App\Http\Requests\SalesReportPaymentIndexRequest;
use App\Http\Resources\DashboardResource;
use App\Http\Resources\SalesReportInvoicePaymentResource;
use App\Http\Resources\SalesReportInvoiceResource;
use App\Http\Resources\SalesReportPaymentResource;
use App\Models\Invoice;
use App\Services\Reports\SalesReport;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalesReportController extends Controller
{
    public function __construct(private SalesReport $report) {}

    public function summary(ReportPeriodRequest $request): DashboardResource
    {
        return new DashboardResource($this->report->summary($request->user(), $request->dateFrom(), $request->dateTo()));
    }

    public function invoices(SalesReportInvoiceIndexRequest $request): AnonymousResourceCollection
    {
        return SalesReportInvoiceResource::collection($this->report->invoices(
            $request->user(),
            $request->dateFrom(),
            $request->dateTo(),
            $request->filters(),
            $request->sortColumn(),
            $request->sortDirection(),
            $request->perPage(),
            $request->page(),
        ));
    }

    public function invoicePayments(ReportPeriodRequest $request, Invoice $invoice): AnonymousResourceCollection
    {
        abort_unless($this->report->canSee($request->user(), $invoice), 404);

        return SalesReportInvoicePaymentResource::collection($this->report->invoicePayments($invoice, $request->dateTo()));
    }

    public function payments(SalesReportPaymentIndexRequest $request): AnonymousResourceCollection
    {
        return SalesReportPaymentResource::collection($this->report->payments(
            $request->user(),
            $request->dateFrom(),
            $request->dateTo(),
            $request->filters(),
            $request->sortColumn(),
            $request->sortDirection(),
            $request->perPage(),
            $request->page(),
        ));
    }
}
