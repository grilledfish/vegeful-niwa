<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCustomerOrderRequest;
use App\Http\Resources\MobileCustomerOrderResource;
use App\Models\CustomerOrder;
use App\Services\CustomerOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class MobileCustomerOrderController extends Controller
{
    public function __construct(private readonly CustomerOrderService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', CustomerOrder::class);

        return MobileCustomerOrderResource::collection(CustomerOrder::query()->with('items')->where('user_id', $request->user()->id)->latest('id')->cursorPaginate(min($request->integer('limit', 20), 100)));
    }

    public function store(StoreCustomerOrderRequest $request): Response
    {
        Gate::authorize('create', CustomerOrder::class);

        return $this->idempotent($request, IdempotencyOperation::CustomerOrderCreate, 'CUSTOMER_ORDER', null, fn () => (new MobileCustomerOrderResource($this->service->create($request->validated(), $request->user())))->response()->setStatusCode(201));
    }

    public function show(Request $request, CustomerOrder $customerOrder): MobileCustomerOrderResource
    {
        abort_unless($customerOrder->user_id === $request->user()->id, 404);

        return new MobileCustomerOrderResource($this->service->load($customerOrder));
    }
}
