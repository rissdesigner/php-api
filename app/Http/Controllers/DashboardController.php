<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardAlertsRequest;
use App\Http\Requests\DashboardAsOfRequest;
use App\Http\Requests\DashboardRequest;
use App\Http\Requests\DashboardSellersRequest;
use App\Http\Requests\DashboardSummaryRequest;
use App\Http\Requests\DashboardTopCustomersRequest;
use App\Http\Resources\DashboardResource;
use App\Services\DashboardService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DashboardController extends Controller
{
    public function __construct(private DashboardService $dashboard) {}

    public function summary(DashboardSummaryRequest $request): DashboardResource
    {
        return new DashboardResource(
            $this->dashboard->summary($request->dateFrom(), $request->dateTo(), $request->userId(), $request->comparePeriod())
        );
    }

    public function receivables(DashboardAsOfRequest $request): DashboardResource
    {
        return new DashboardResource($this->dashboard->receivables($request->asOf(), $request->userId()));
    }

    public function alerts(DashboardAlertsRequest $request): DashboardResource
    {
        return new DashboardResource(
            $this->dashboard->alerts($request->asOf(), $request->userId(), $request->expiringDays())
        );
    }

    public function winRate(DashboardRequest $request): DashboardResource
    {
        return new DashboardResource(
            $this->dashboard->winRate($request->dateFrom(), $request->dateTo(), $request->userId())
        );
    }

    public function opportunitiesByStatus(DashboardRequest $request): AnonymousResourceCollection
    {
        return DashboardResource::collection(
            $this->dashboard->opportunitiesByStatus($request->dateFrom(), $request->dateTo(), $request->userId())
        );
    }

    public function invoicesByStatus(DashboardRequest $request): AnonymousResourceCollection
    {
        return DashboardResource::collection(
            $this->dashboard->invoicesByStatus($request->dateFrom(), $request->dateTo(), $request->userId())
        );
    }

    public function topCustomers(DashboardTopCustomersRequest $request): AnonymousResourceCollection
    {
        return DashboardResource::collection(
            $this->dashboard->topCustomers($request->dateFrom(), $request->dateTo(), $request->userId(), $request->limit())
        );
    }

    public function sellers(DashboardSellersRequest $request): AnonymousResourceCollection
    {
        return DashboardResource::collection(
            $this->dashboard->sellers($request->dateFrom(), $request->dateTo(), $request->userId())
        );
    }
}
