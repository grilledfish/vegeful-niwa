<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSaleItemRequest;
use App\Http\Requests\UpdateSaleItemRequest;
use App\Http\Resources\SaleItemResource;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\SaleService;
use Illuminate\Support\Facades\Gate;

class SaleItemController extends Controller
{
    public function __construct(private readonly SaleService $service) {}

    public function store(StoreSaleItemRequest $request, Sale $sale): SaleItemResource
    {
        Gate::authorize('update', $sale);

        return new SaleItemResource($this->service->addItem($sale, $request->validated()));
    }

    public function update(UpdateSaleItemRequest $request, SaleItem $saleItem): SaleItemResource
    {
        Gate::authorize('update', $saleItem->sale);

        return new SaleItemResource($this->service->updateItem($saleItem, $request->validated()));
    }

    public function destroy(SaleItem $saleItem)
    {
        Gate::authorize('update', $saleItem->sale);
        $this->service->deleteItem($saleItem);

        return response()->noContent();
    }
}
