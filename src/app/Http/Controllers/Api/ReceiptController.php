<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelReceiptRequest;
use App\Http\Requests\ConfirmReceiptRequest;
use App\Http\Requests\ListReceiptRequest;
use App\Http\Requests\ReverseTransactionRequest;
use App\Http\Requests\StoreReceiptRequest;
use App\Http\Requests\UpdateReceiptRequest;
use App\Http\Resources\ReceiptResource;
use App\Models\Receipt;
use App\Services\ReceiptService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ReceiptController extends Controller
{
    public function __construct(private readonly ReceiptService $service) {}

    public function index(ListReceiptRequest $request)
    {
        Gate::authorize('viewAny', Receipt::class);
        $input = $request->validated();
        $query = Receipt::query()->with(['purchase.supplier', 'receivedBy'])->filter($input);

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

    public function confirm(ConfirmReceiptRequest $request, Receipt $receipt): Response
    {
        Gate::authorize('confirm', $receipt);

        return $this->idempotent($request, IdempotencyOperation::ReceiptConfirm, 'RECEIPT', $receipt->id, fn () => new ReceiptResource($this->service->confirm($receipt, $request->user())));
    }

    public function cancel(CancelReceiptRequest $request, Receipt $receipt): Response
    {
        Gate::authorize('cancel', $receipt);

        return $this->idempotent($request, IdempotencyOperation::ReceiptCancel, 'RECEIPT', $receipt->id, fn () => new ReceiptResource($this->service->cancel($receipt, $request->user(), $request->validated('reason'))));
    }

    public function reverse(ReverseTransactionRequest $request, Receipt $receipt): Response
    {
        Gate::authorize('reverse', $receipt);

        return $this->idempotent($request, IdempotencyOperation::ReceiptReverse, 'RECEIPT', $receipt->id, fn () => new ReceiptResource($this->service->reverse($receipt, $request->user(), $request->validated('reason'))));
    }
}
