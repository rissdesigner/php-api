<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportPeriodRequest;
use App\Http\Requests\SellersReportDetailRequest;
use App\Http\Requests\SellersReportIndexRequest;
use App\Http\Resources\ContactListResource;
use App\Http\Resources\DashboardResource;
use App\Http\Resources\EventListResource;
use App\Http\Resources\OpportunityListResource;
use App\Http\Resources\QuoteListResource;
use App\Http\Resources\SalesReportInvoiceResource;
use App\Http\Resources\SalesReportPaymentResource;
use App\Http\Resources\SellersReportResource;
use App\Models\User;
use App\Services\Reports\SellersReport;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SellersReportController extends Controller
{
    public function __construct(private SellersReport $report) {}

    public function index(SellersReportIndexRequest $request): AnonymousResourceCollection
    {
        return SellersReportResource::collection($this->report->sellers(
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

    public function summary(ReportPeriodRequest $request): DashboardResource
    {
        return new DashboardResource($this->report->summary($request->user(), $request->dateFrom(), $request->dateTo()));
    }

    /**
     * One list of the expanded row, paginated: $records is one of SellersReport::RECORDS.
     */
    public function show(SellersReportDetailRequest $request, int $user, string $records): AnonymousResourceCollection
    {
        // A deleted user can still have records in the period, so the id is looked up with trashed ones.
        $seller = User::withTrashed()->findOrFail($user);
        $page = $this->report->detail(
            $request->user(),
            $seller,
            $records,
            $request->dateFrom(),
            $request->dateTo(),
            $request->perPage(),
            $request->page(),
        );

        abort_if($page === null, 404);

        $resource = match ($records) {
            'invoices' => SalesReportInvoiceResource::class,
            'payments' => SalesReportPaymentResource::class,
            'quotes' => QuoteListResource::class,
            'contacts' => ContactListResource::class,
            'opportunities' => OpportunityListResource::class,
            'events' => EventListResource::class,
        };

        return $resource::collection($page);
    }
}
