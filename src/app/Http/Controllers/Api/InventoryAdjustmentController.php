<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInventoryAdjustmentRequest;
use App\Http\Resources\InventoryAdjustmentResource;
use App\Models\InventoryAdjustment;
use App\Services\InventoryOperationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InventoryAdjustmentController extends Controller
{
    public function __construct(private readonly InventoryOperationService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', InventoryAdjustment::class);

        return InventoryAdjustmentResource::collection(InventoryAdjustment::query()->with(['ingredient', 'createdBy'])->orderByDesc('occurred_at')->paginate(min(max($request->integer('per_page', 20), 1), 100)));
    }

    public function store(StoreInventoryAdjustmentRequest $request): InventoryAdjustmentResource
    {
        Gate::authorize('create', InventoryAdjustment::class);

        return new InventoryAdjustmentResource($this->service->createAdjustment($request->validated(), $request->user()));
    }

    public function show(InventoryAdjustment $inventoryAdjustment): InventoryAdjustmentResource
    {
        Gate::authorize('view', $inventoryAdjustment);

        return new InventoryAdjustmentResource($inventoryAdjustment->load(['ingredient', 'createdBy', 'confirmedBy']));
    }
}
