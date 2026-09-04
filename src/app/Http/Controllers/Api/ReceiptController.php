<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CancelReceiptRequest;
use App\Http\Requests\ConfirmReceiptRequest;
use App\Http\Requests\ListReceiptRequest;
use App\Http\Requests\StoreReceiptRequest;
use App\Http\Requests\UpdateReceiptRequest;
use App\Http\Resources\ReceiptResource;
use App\Models\Receipt;
use App\Services\ReceiptService;
use Illuminate\Support\Facades\Gate;

class ReceiptController extends Controller
{
    public function __construct(private readonly ReceiptService $service) {}

    public function index(ListReceiptRequest $request)
    {
        Gate::authorize('viewAny', Receipt::class);
        $input = $request->validated();
        $query = Receipt::query()->with(['purchase.supplier', 'receivedBy']);
        if (isset($input['receipt_no'])) {
            $query->whereRaw('LOWER(receipt_no) LIKE ?', ['%'.mb_strtolower($input['receipt_no']).'%']);
        }
        if (isset($input['purchase_no'])) {
            $query->whereHas('purchase', fn ($purchase) => $purchase->whereRaw('LOWER(purchase_no) LIKE ?', ['%'.mb_strtolower($input['purchase_no']).'%']));
        }
        if (isset($input['status'])) {
            $query->where('status', $input['status']);
        }
        if (isset($input['business_date_from'])) {
            $query->whereDate('business_date', '>=', $input['business_date_from']);
        }
        if (isset($input['business_date_to'])) {
            $query->whereDate('business_date', '<=', $input['business_date_to']);
        }

        return ReceiptResource::collection($query->orderBy($input['sort'] ?? 'received_at', $input['direction'] ?? 'desc')->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function store(StoreReceiptRequest $request): ReceiptResource
    {
        Gate::authorize('create', Receipt::class);

        return new ReceiptResource($this->service->create($request->validated(), $request->user()));
    }

    public function show(Receipt $receipt): ReceiptResource
    {
        Gate::authorize('view', $receipt);

        return new ReceiptResource($receipt->load(['purchase.supplier', 'items.purchaseItem', 'items.ingredient', 'receivedBy', 'confirmedBy', 'cancelledBy']));
    }

    public function update(UpdateReceiptRequest $request, Receipt $receipt): ReceiptResource
    {
        Gate::authorize('update', $receipt);

        return new ReceiptResource($this->service->update($receipt, $request->validated()));
    }

    public function confirm(ConfirmReceiptRequest $request, Receipt $receipt): ReceiptResource
    {
        Gate::authorize('confirm', $receipt);

        return new ReceiptResource($this->service->confirm($receipt, $request->user()));
    }

    public function cancel(CancelReceiptRequest $request, Receipt $receipt): ReceiptResource
    {
        Gate::authorize('cancel', $receipt);

        return new ReceiptResource($this->service->cancel($receipt, $request->user(), $request->validated('reason')));
    }
}
