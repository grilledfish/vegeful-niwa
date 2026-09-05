<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\InventoryDashboardRequest;
use App\Http\Resources\InventoryDashboardResource;
use App\Services\InventoryDashboardService;
use Illuminate\Support\Facades\Gate;

class InventoryDashboardController extends Controller
{
    public function __construct(private readonly InventoryDashboardService $service) {}

    public function summary(InventoryDashboardRequest $request): InventoryDashboardResource
    {
        Gate::authorize('viewInventoryDashboard');

        return new InventoryDashboardResource($this->service->getSummary());
    }

    public function ingredients(InventoryDashboardRequest $request): InventoryDashboardResource
    {
        Gate::authorize('viewInventoryDashboard');

        return new InventoryDashboardResource($this->service->getIngredientStocks($request->validated()));
    }

    public function lowStock(InventoryDashboardRequest $request): InventoryDashboardResource
    {
        Gate::authorize('viewInventoryDashboard');

        return new InventoryDashboardResource($this->service->getLowStockIngredients($request->validated()));
    }
}
