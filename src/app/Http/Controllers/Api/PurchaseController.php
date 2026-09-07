<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelPurchaseRequest;
use App\Http\Requests\ConfirmPurchaseRequest;
use App\Http\Requests\ListPurchaseRequest;
use App\Http\Requests\StorePurchaseRequest;
use App\Http\Requests\UpdatePurchaseRequest;
use App\Http\Resources\PurchaseResource;
use App\Models\Purchase;
use App\Services\PurchaseService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class PurchaseController extends Controller
{
    public function __construct(private readonly PurchaseService $service) {}

    public function index(ListPurchaseRequest $request)
    {
        Gate::authorize('viewAny', Purchase::class);
        $input = $request->validated();
        $query = Purchase::query()->with(['supplier', 'createdBy'])->filter($input);

        return PurchaseResource::collection($query->orderBy($input['sort'] ?? 'purchase_date', $input['direction'] ?? 'desc')->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function store(StorePurchaseRequest $request): PurchaseResource
    {
        Gate::authorize('create', Purchase::class);

        return new PurchaseResource($this->service->create($request->validated(), $request->user()));
    }

    public function show(Purchase $purchase): PurchaseResource
    {
        Gate::authorize('view', $purchase);

        return new PurchaseResource($purchase->load(['supplier', 'items' => fn ($query) => $query->with('ingredient')->withConfirmedInspectionLoss(), 'createdBy', 'confirmedBy', 'cancelledBy']));
    }

    public function update(UpdatePurchaseRequest $request, Purchase $purchase): PurchaseResource
    {
        Gate::authorize('update', $purchase);

        return new PurchaseResource($this->service->update($purchase, $request->validated()));
    }

    public function confirm(ConfirmPurchaseRequest $request, Purchase $purchase): Response
    {
        Gate::authorize('confirm', $purchase);

        return $this->idempotent($request, IdempotencyOperation::PurchaseConfirm, 'PURCHASE', $purchase->id, fn () => new PurchaseResource($this->service->orderPurchase($purchase, $request->user())));
    }

    public function order(ConfirmPurchaseRequest $request, Purchase $purchase): Response
    {
        Gate::authorize('order', $purchase);

        return $this->idempotent($request, IdempotencyOperation::PurchaseConfirm, 'PURCHASE', $purchase->id, fn () => new PurchaseResource($this->service->orderPurchase($purchase, $request->user())));
    }

    public function cancel(CancelPurchaseRequest $request, Purchase $purchase): Response
    {
        Gate::authorize('cancel', $purchase);

        return $this->idempotent($request, IdempotencyOperation::PurchaseCancel, 'PURCHASE', $purchase->id, fn () => new PurchaseResource($this->service->cancel($purchase, $request->user(), $request->validated('reason'))));
    }
}
