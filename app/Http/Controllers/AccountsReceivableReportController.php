<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountsReceivableIndexRequest;
use App\Http\Requests\ReportAsOfRequest;
use App\Http\Resources\AccountsReceivableDetailResource;
use App\Http\Resources\AccountsReceivableResource;
use App\Http\Resources\DashboardResource;
use App\Models\Contact;
use App\Services\Reports\AccountsReceivableReport;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AccountsReceivableReportController extends Controller
{
    public function __construct(private AccountsReceivableReport $report) {}

    public function index(AccountsReceivableIndexRequest $request): AnonymousResourceCollection
    {
        return AccountsReceivableResource::collection($this->report->customers(
            $request->user(),
            $request->dateFrom(),
            $request->dateTo(),
            $request->asOf(),
            $request->filters(),
            $request->sortColumn(),
            $request->sortDirection(),
            $request->perPage(),
            $request->page(),
        ));
    }

    public function summary(ReportAsOfRequest $request): DashboardResource
    {
        return new DashboardResource($this->report->summary(
            $request->user(),
            $request->dateFrom(),
            $request->dateTo(),
            $request->asOf(),
        ));
    }

    public function show(ReportAsOfRequest $request, int $contact): AccountsReceivableDetailResource
    {
        // A deleted customer can still owe invoices of the period, so the id is looked up with trashed ones.
        $customer = Contact::withTrashed()->findOrFail($contact);
        $detail = $this->report->detail($request->user(), $customer, $request->dateFrom(), $request->dateTo(), $request->asOf());

        abort_if($detail === null, 404);

        return new AccountsReceivableDetailResource($detail);
    }
}
