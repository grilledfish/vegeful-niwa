<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateReorderPurchasesRequest;
use App\Http\Resources\ReorderPurchaseCreationResource;
use App\Models\Purchase;
use App\Services\ReorderPurchaseService;
use Illuminate\Support\Facades\Gate;

class ReorderPurchaseController extends Controller
{
    public function __construct(private readonly ReorderPurchaseService $service) {}

    public function store(CreateReorderPurchasesRequest $request): ReorderPurchaseCreationResource
    {
        Gate::authorize('create', Purchase::class);

        return new ReorderPurchaseCreationResource(['purchases' => $this->service->createDraftPurchases($request->validated(), $request->user())]);
    }
}
