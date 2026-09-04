<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CancelInventoryCountRequest;
use App\Http\Requests\ConfirmInventoryCountRequest;
use App\Http\Requests\StoreInventoryCountRequest;
use App\Http\Requests\UpdateInventoryCountRequest;
use App\Http\Resources\InventoryCountResource;
use App\Models\InventoryCount;
use App\Services\InventoryOperationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InventoryCountController extends Controller
{
    public function __construct(private readonly InventoryOperationService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', InventoryCount::class);
        $query = InventoryCount::query()->with('countedBy');
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('inventory_no')) {
            $query->whereRaw('LOWER(count_batch_no) LIKE ?', ['%'.mb_strtolower($request->string('inventory_no')).'%']);
        }

        return InventoryCountResource::collection($query->orderByDesc('counted_at')->paginate(min(max($request->integer('per_page', 20), 1), 100)));
    }

    public function store(StoreInventoryCountRequest $request): InventoryCountResource
    {
        Gate::authorize('create', InventoryCount::class);

        return new InventoryCountResource($this->service->createCount($request->validated(), $request->user()));
    }

    public function show(InventoryCount $inventoryCount): InventoryCountResource
    {
        Gate::authorize('view', $inventoryCount);

        return new InventoryCountResource($inventoryCount->load(['items.ingredient', 'countedBy', 'confirmedBy', 'cancelledBy']));
    }

    public function update(UpdateInventoryCountRequest $request, InventoryCount $inventoryCount): InventoryCountResource
    {
        Gate::authorize('update', $inventoryCount);

        return new InventoryCountResource($this->service->updateCount($inventoryCount, $request->validated()));
    }

    public function confirm(ConfirmInventoryCountRequest $request, InventoryCount $inventoryCount): InventoryCountResource
    {
        Gate::authorize('confirm', $inventoryCount);

        return new InventoryCountResource($this->service->confirmCount($inventoryCount, $request->user()));
    }

    public function cancel(CancelInventoryCountRequest $request, InventoryCount $inventoryCount): InventoryCountResource
    {
        Gate::authorize('cancel', $inventoryCount);

        return new InventoryCountResource($this->service->cancelCount($inventoryCount, $request->user(), $request->validated('reason')));
    }
}
