<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReverseTransactionRequest;
use App\Http\Requests\StoreInventoryAdjustmentRequest;
use App\Http\Resources\InventoryAdjustmentResource;
use App\Models\InventoryAdjustment;
use App\Services\InventoryOperationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class InventoryAdjustmentController extends Controller
{
    public function __construct(private readonly InventoryOperationService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', InventoryAdjustment::class);

        return InventoryAdjustmentResource::collection(InventoryAdjustment::query()->with(['ingredient', 'createdBy'])->orderByDesc('occurred_at')->paginate(min(max($request->integer('per_page', 20), 1), 100)));
    }

    public function store(StoreInventoryAdjustmentRequest $request): Response
    {
        Gate::authorize('create', InventoryAdjustment::class);

        return $this->idempotent($request, IdempotencyOperation::InventoryAdjust, 'INVENTORY_ADJUSTMENT', null, fn () => new InventoryAdjustmentResource($this->service->createAdjustment($request->validated(), $request->user())));
    }

    public function show(InventoryAdjustment $inventoryAdjustment): InventoryAdjustmentResource
    {
        Gate::authorize('view', $inventoryAdjustment);

        return new InventoryAdjustmentResource($inventoryAdjustment->load(['ingredient', 'createdBy', 'confirmedBy', 'cancelledBy']));
    }

    public function reverse(ReverseTransactionRequest $request, InventoryAdjustment $inventoryAdjustment): Response
    {
        Gate::authorize('reverse', $inventoryAdjustment);

        return $this->idempotent($request, IdempotencyOperation::InventoryAdjustmentReverse, 'INVENTORY_ADJUSTMENT', $inventoryAdjustment->id, fn () => new InventoryAdjustmentResource($this->service->reverseAdjustment($inventoryAdjustment, $request->user(), $request->validated('reason'))));
    }
}
