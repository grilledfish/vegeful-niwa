<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Http\Requests\RejectOrderRecommendationRequest;
use App\Http\Requests\StoreOrderRecommendationRequest;
use App\Http\Requests\UpdateOrderRecommendationRequest;
use App\Http\Resources\OrderRecommendationResource;
use App\Models\OrderRecommendation;
use App\Services\OrderRecommendationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class OrderRecommendationController extends Controller
{
    public function __construct(private readonly OrderRecommendationService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', OrderRecommendation::class);
        $input = $request->validate(['status' => ['sometimes', 'in:PROPOSED,APPROVED,REJECTED'], 'date_from' => ['sometimes', 'date_format:Y-m-d'], 'date_to' => ['sometimes', 'date_format:Y-m-d'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = OrderRecommendation::query()->with(['items.ingredient', 'items.supplier', 'purchases']);
        $query->when($input['status'] ?? null, fn ($q, $value) => $q->where('status', $value));
        $query->when($input['date_from'] ?? null, fn ($q, $value) => $q->whereDate('business_date', '>=', $value));
        $query->when($input['date_to'] ?? null, fn ($q, $value) => $q->whereDate('business_date', '<=', $value));

        return OrderRecommendationResource::collection($query->latest('business_date')->latest('id')->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function store(StoreOrderRecommendationRequest $request): OrderRecommendationResource
    {
        Gate::authorize('create', OrderRecommendation::class);

        return new OrderRecommendationResource($this->service->create($request->validated(), $request->user()));
    }

    public function show(OrderRecommendation $orderRecommendation): OrderRecommendationResource
    {
        Gate::authorize('view', $orderRecommendation);

        return new OrderRecommendationResource($orderRecommendation->load(['items.ingredient', 'items.supplier', 'purchases', 'createdBy', 'approvedBy', 'rejectedBy']));
    }

    public function update(UpdateOrderRecommendationRequest $request, OrderRecommendation $orderRecommendation): OrderRecommendationResource
    {
        Gate::authorize('update', $orderRecommendation);

        return new OrderRecommendationResource($this->service->update($orderRecommendation, $request->validated(), $request->user()));
    }

    public function approve(Request $request, OrderRecommendation $orderRecommendation): Response
    {
        Gate::authorize('approve', $orderRecommendation);

        return $this->idempotent($request, IdempotencyOperation::OrderRecommendationApprove, 'ORDER_RECOMMENDATION', $orderRecommendation->id, fn () => new OrderRecommendationResource($this->service->approve($orderRecommendation, $request->user())));
    }

    public function reject(RejectOrderRecommendationRequest $request, OrderRecommendation $orderRecommendation): Response
    {
        Gate::authorize('reject', $orderRecommendation);

        return $this->idempotent($request, IdempotencyOperation::OrderRecommendationReject, 'ORDER_RECOMMENDATION', $orderRecommendation->id, fn () => new OrderRecommendationResource($this->service->reject($orderRecommendation, $request->validated('reason'), $request->user())));
    }
}
