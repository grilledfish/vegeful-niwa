<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DailyOperationsRequest;
use App\Http\Resources\DailyOperationsResource;
use App\Services\DailyOperationsService;
use Illuminate\Support\Facades\Gate;

class DailyOperationsController extends Controller
{
    public function __construct(private readonly DailyOperationsService $service) {}

    public function __invoke(DailyOperationsRequest $request): DailyOperationsResource
    {
        Gate::authorize('viewDashboard');

        return new DailyOperationsResource($this->service->summarize($request->validated('business_date')));
    }
}
