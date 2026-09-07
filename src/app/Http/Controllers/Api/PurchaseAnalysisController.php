<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseAnalysisRequest;
use App\Http\Resources\PurchaseAnalysisResource;
use App\Services\PurchaseAnalysisService;
use Illuminate\Support\Facades\Gate;

class PurchaseAnalysisController extends Controller
{
    public function __construct(private readonly PurchaseAnalysisService $service) {}

    public function __invoke(PurchaseAnalysisRequest $request): PurchaseAnalysisResource
    {
        Gate::authorize('viewPurchaseAnalysis');
        $input = $request->validated();

        return new PurchaseAnalysisResource($this->service->analyze($input['from'], $input['to']));
    }
}
