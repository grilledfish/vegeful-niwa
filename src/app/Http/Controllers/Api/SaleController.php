<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListSaleRequest;
use App\Http\Requests\StoreSaleRequest;
use App\Http\Requests\UpdateSaleRequest;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SaleController extends Controller
{
    public function __construct(private readonly SaleService $service) {}

    public function index(ListSaleRequest $request)
    {
        Gate::authorize('viewAny', Sale::class);
        $input = $request->validated();
        $query = Sale::query()->with(['items.sale', 'items.product', 'items.recipeVersion.recipe', 'items.costs.ingredient', 'createdBy', 'confirmedBy']);
        if (isset($input['status'])) {
            $query->where('status', $input['status']);
        }
        if (isset($input['sold_at_from'])) {
            $query->where('sold_at', '>=', $input['sold_at_from']);
        }
        if (isset($input['sold_at_to'])) {
            $query->where('sold_at', '<=', $input['sold_at_to']);
        }

        return SaleResource::collection($query->orderByDesc('sold_at')->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function store(StoreSaleRequest $request): SaleResource
    {
        Gate::authorize('create', Sale::class);

        return new SaleResource($this->service->createSale($request->validated(), $request->user()));
    }

    public function show(Sale $sale): SaleResource
    {
        Gate::authorize('view', $sale);

        return new SaleResource($sale->load(['items.sale', 'items.product', 'items.recipeVersion.recipe', 'items.costs.ingredient', 'createdBy', 'confirmedBy']));
    }

    public function update(UpdateSaleRequest $request, Sale $sale): SaleResource
    {
        Gate::authorize('update', $sale);

        return new SaleResource($this->service->updateSale($sale, $request->validated()));
    }

    public function destroy(Sale $sale)
    {
        Gate::authorize('delete', $sale);
        $this->service->deleteDraftSale($sale);

        return response()->noContent();
    }

    public function confirm(Request $request, Sale $sale): SaleResource
    {
        Gate::authorize('confirm', $sale);

        return new SaleResource($this->service->confirmSale($sale, $request->user()));
    }
}
