<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDirectPurchaseRequest;
use App\Http\Resources\DirectPurchaseResource;
use App\Models\Purchase;
use App\Services\DirectPurchaseService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class DirectPurchaseController extends Controller
{
    public function __construct(private readonly DirectPurchaseService $service) {}

    public function store(StoreDirectPurchaseRequest $request): Response
    {
        Gate::authorize('create', Purchase::class);

        return $this->idempotent($request, IdempotencyOperation::DirectPurchaseRecord, 'DIRECT_PURCHASE', null, fn () => new DirectPurchaseResource($this->service->record($request->validated(), $request->user())));
    }
}
