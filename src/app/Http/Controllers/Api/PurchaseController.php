<?php

namespace App\Http\Controllers\Api;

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

class PurchaseController extends Controller
{
    public function __construct(private readonly PurchaseService $service) {}

    public function index(ListPurchaseRequest $request)
    {
        Gate::authorize('viewAny', Purchase::class);
        $input = $request->validated();
        $query = Purchase::query()->with(['supplier', 'createdBy']);
        if (isset($input['purchase_no'])) {
            $query->whereRaw('LOWER(purchase_no) LIKE ?', ['%'.mb_strtolower($input['purchase_no']).'%']);
        }
        if (isset($input['supplier'])) {
            $query->whereHas('supplier', fn ($supplier) => $supplier->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($input['supplier']).'%'])->orWhereRaw('LOWER(supplier_code) LIKE ?', ['%'.mb_strtolower($input['supplier']).'%']));
        }
        if (isset($input['status'])) {
            $query->where('status', $input['status']);
        }
        foreach (['purchase_date', 'expected_date'] as $field) {
            if (isset($input["{$field}_from"])) {
                $query->whereDate($field, '>=', $input["{$field}_from"]);
            }
            if (isset($input["{$field}_to"])) {
                $query->whereDate($field, '<=', $input["{$field}_to"]);
            }
        }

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

        return new PurchaseResource($purchase->load(['supplier', 'items.ingredient', 'createdBy', 'confirmedBy', 'cancelledBy']));
    }

    public function update(UpdatePurchaseRequest $request, Purchase $purchase): PurchaseResource
    {
        Gate::authorize('update', $purchase);

        return new PurchaseResource($this->service->update($purchase, $request->validated()));
    }

    public function confirm(ConfirmPurchaseRequest $request, Purchase $purchase): PurchaseResource
    {
        Gate::authorize('confirm', $purchase);

        return new PurchaseResource($this->service->confirm($purchase, $request->user()));
    }

    public function cancel(CancelPurchaseRequest $request, Purchase $purchase): PurchaseResource
    {
        Gate::authorize('cancel', $purchase);

        return new PurchaseResource($this->service->cancel($purchase, $request->user(), $request->validated('reason')));
    }
}
