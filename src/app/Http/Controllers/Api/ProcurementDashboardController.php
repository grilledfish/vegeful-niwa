<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProcurementDashboardRequest;
use App\Models\Purchase;
use App\Services\ProcurementDashboardService;
use Illuminate\Support\Facades\Gate;

class ProcurementDashboardController extends Controller
{
    public function __construct(private readonly ProcurementDashboardService $service) {}

    public function __invoke(ProcurementDashboardRequest $request): array
    {
        Gate::authorize('viewAny', Purchase::class);

        return ['data' => $this->service->summarize($request->validated('from'), $request->validated('to'))];
    }
}
