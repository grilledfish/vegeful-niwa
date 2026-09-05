<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DashboardRequest;
use App\Http\Resources\DashboardResource;
use App\Services\DashboardService;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $service) {}

    public function summary(DashboardRequest $request): DashboardResource
    {
        Gate::authorize('viewDashboard');
        $input = $request->validated();

        return new DashboardResource($this->service->getSummary($input['from'], $input['to']));
    }

    public function daily(DashboardRequest $request): DashboardResource
    {
        Gate::authorize('viewDashboard');
        $input = $request->validated();

        return new DashboardResource($this->service->getDailyBreakdown($input['from'], $input['to']));
    }

    public function monthly(DashboardRequest $request): DashboardResource
    {
        Gate::authorize('viewDashboard');
        $input = $request->validated();

        return new DashboardResource($this->service->getMonthlyBreakdown($input['from'], $input['to']));
    }

    public function products(DashboardRequest $request): DashboardResource
    {
        Gate::authorize('viewDashboard');
        $input = $request->validated();

        return new DashboardResource($this->service->getProductBreakdown($input['from'], $input['to'], $input['sort'] ?? 'sales_amount', $input['direction'] ?? 'desc', $input['limit'] ?? null));
    }

    public function topProducts(DashboardRequest $request): DashboardResource
    {
        Gate::authorize('viewDashboard');
        $input = $request->validated();

        return new DashboardResource($this->service->getTopProducts($input['from'], $input['to'], $input['limit'] ?? 5));
    }
}
