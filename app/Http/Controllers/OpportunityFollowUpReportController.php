<?php

namespace App\Http\Controllers;

use App\Http\Requests\OpportunityFollowUpIndexRequest;
use App\Http\Requests\ReportPeriodRequest;
use App\Http\Resources\DashboardResource;
use App\Http\Resources\OpportunityFollowUpDetailResource;
use App\Http\Resources\OpportunityFollowUpResource;
use App\Models\Opportunity;
use App\Services\Reports\OpportunityFollowUpReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OpportunityFollowUpReportController extends Controller
{
    public function __construct(private OpportunityFollowUpReport $report) {}

    public function index(OpportunityFollowUpIndexRequest $request): AnonymousResourceCollection
    {
        return OpportunityFollowUpResource::collection($this->report->paginate(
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

    public function show(Request $request, Opportunity $opportunity): OpportunityFollowUpDetailResource
    {
        abort_unless($opportunity->isVisibleTo($request->user()), 404);

        return new OpportunityFollowUpDetailResource($this->report->detail($opportunity));
    }
}
