<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Http\Requests\MarkPurchaseFaxSentRequest;
use App\Http\Resources\PurchaseFaxDocumentResource;
use App\Models\Purchase;
use App\Models\PurchaseFaxDocument;
use App\Services\PurchaseFaxDocumentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class PurchaseFaxDocumentController extends Controller
{
    public function __construct(private readonly PurchaseFaxDocumentService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Purchase::class);
        $input = $request->validate(['status' => ['sometimes', 'in:GENERATED,SENT'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = PurchaseFaxDocument::query()->with('purchase.supplier');
        $query->when($input['status'] ?? null, fn ($q, $status) => $q->where('status', $status));

        return PurchaseFaxDocumentResource::collection($query->latest('id')->paginate($input['per_page'] ?? 20));
    }

    public function output(Request $request, Purchase $purchase): PurchaseFaxDocumentResource
    {
        Gate::authorize('order', $purchase);

        return new PurchaseFaxDocumentResource($this->service->output($purchase, $request->user()));
    }

    public function show(PurchaseFaxDocument $purchaseFaxDocument): PurchaseFaxDocumentResource
    {
        Gate::authorize('view', $purchaseFaxDocument->purchase);

        return new PurchaseFaxDocumentResource($purchaseFaxDocument);
    }

    public function markSent(MarkPurchaseFaxSentRequest $request, PurchaseFaxDocument $purchaseFaxDocument): Response
    {
        Gate::authorize('order', $purchaseFaxDocument->purchase);

        return $this->idempotent($request, IdempotencyOperation::PurchaseFaxMarkSent, 'PURCHASE_FAX_DOCUMENT', $purchaseFaxDocument->id, fn () => new PurchaseFaxDocumentResource($this->service->markSent($purchaseFaxDocument, $request->user(), $request->validated('note'))));
    }

    public function print(PurchaseFaxDocument $purchaseFaxDocument)
    {
        Gate::authorize('view', $purchaseFaxDocument->purchase);

        return response()->view('purchase-fax-document', ['document' => $purchaseFaxDocument->document_snapshot]);
    }
}
