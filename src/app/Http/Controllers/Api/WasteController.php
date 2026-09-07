<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelWasteRequest;
use App\Http\Requests\ConfirmWasteRequest;
use App\Http\Requests\ReverseTransactionRequest;
use App\Http\Requests\StoreWasteRequest;
use App\Http\Requests\UpdateWasteRequest;
use App\Http\Resources\WasteResource;
use App\Models\Waste;
use App\Services\InventoryOperationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class WasteController extends Controller
{
    public function __construct(private readonly InventoryOperationService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Waste::class);

        return WasteResource::collection(Waste::query()->with('ingredient')->orderByDesc('wasted_at')->paginate(min(max($request->integer('per_page', 20), 1), 100)));
    }

    public function store(StoreWasteRequest $request): WasteResource
    {
        Gate::authorize('create', Waste::class);

        return new WasteResource($this->service->createWaste($request->validated(), $request->user()));
    }

    public function show(Waste $waste): WasteResource
    {
        Gate::authorize('view', $waste);

        return new WasteResource($waste->load(['ingredient', 'createdBy', 'confirmedBy', 'cancelledBy']));
    }

    public function update(UpdateWasteRequest $request, Waste $waste): WasteResource
    {
        Gate::authorize('update', $waste);

        return new WasteResource($this->service->updateWaste($waste, $request->validated()));
    }

    public function confirm(ConfirmWasteRequest $request, Waste $waste): Response
    {
        Gate::authorize('confirm', $waste);

        return $this->idempotent($request, IdempotencyOperation::WasteConfirm, 'WASTE', $waste->id, fn () => new WasteResource($this->service->confirmWaste($waste, $request->user())));
    }

    public function cancel(CancelWasteRequest $request, Waste $waste): Response
    {
        Gate::authorize('cancel', $waste);

        return $this->idempotent($request, IdempotencyOperation::WasteCancel, 'WASTE', $waste->id, fn () => new WasteResource($this->service->cancelWaste($waste, $request->user())));
    }

    public function reverse(ReverseTransactionRequest $request, Waste $waste): Response
    {
        Gate::authorize('reverse', $waste);

        return $this->idempotent($request, IdempotencyOperation::WasteReverse, 'WASTE', $waste->id, fn () => new WasteResource($this->service->reverseWaste($waste, $request->user(), $request->validated('reason'))));
    }
}
