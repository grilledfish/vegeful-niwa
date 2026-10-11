<?php

namespace App\Http\Controllers\Api;

use App\Enums\CustomerOrderStatus;
use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCustomerOrderRequest;
use App\Http\Requests\UpdateCustomerOrderStatusRequest;
use App\Http\Resources\CustomerOrderResource;
use App\Models\CustomerOrder;
use App\Services\CustomerOrderFulfillmentService;
use App\Services\CustomerOrderService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class CustomerOrderController extends Controller
{
    public function __construct(private readonly CustomerOrderService $service, private readonly CustomerOrderFulfillmentService $fulfillmentService) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CustomerOrder::class);
        $query = CustomerOrder::query()->with(['store', 'pickupSlot', 'items'])->latest('id');
        if (! $request->user()->hasAnyRole(['ADMIN', 'OWNER'])) {
            $query->where('user_id', $request->user()->id);
        }

        return CustomerOrderResource::collection($query->paginate(50));
    }

    public function store(StoreCustomerOrderRequest $request): Response
    {
        Gate::authorize('create', CustomerOrder::class);

        return $this->idempotent($request, IdempotencyOperation::CustomerOrderCreate, 'CUSTOMER_ORDER', null, fn () => (new CustomerOrderResource($this->service->create($request->validated(), $request->user())))->response()->setStatusCode(201));
    }

    public function show(CustomerOrder $customerOrder): CustomerOrderResource
    {
        Gate::authorize('view', $customerOrder);

        return new CustomerOrderResource($this->service->load($customerOrder));
    }

    public function accept(Request $request, CustomerOrder $customerOrder): Response
    {
        Gate::authorize('fulfill', $customerOrder);

        return $this->idempotent($request, IdempotencyOperation::CustomerOrderAccept, 'CUSTOMER_ORDER', $customerOrder->id, fn () => new CustomerOrderResource($this->fulfillmentService->accept($customerOrder, $request->user())));
    }

    public function updateStatus(UpdateCustomerOrderStatusRequest $request, CustomerOrder $customerOrder): Response
    {
        Gate::authorize('fulfill', $customerOrder);
        $data = $request->validated();

        return $this->idempotent($request, IdempotencyOperation::CustomerOrderStatusUpdate, 'CUSTOMER_ORDER', $customerOrder->id, fn () => new CustomerOrderResource($this->fulfillmentService->transition($customerOrder, CustomerOrderStatus::from($data['status']), $data['version'], $request->user())));
    }

    public function cancel(Request $request, CustomerOrder $customerOrder): Response
    {
        Gate::authorize('view', $customerOrder);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000'], 'version' => ['required', 'integer', 'min:1']]);

        return $this->idempotent($request, IdempotencyOperation::CustomerOrderCancel, 'CUSTOMER_ORDER', $customerOrder->id, fn () => new CustomerOrderResource($this->fulfillmentService->cancel($customerOrder, $data['reason'], $data['version'], $request->user())));
    }
}
