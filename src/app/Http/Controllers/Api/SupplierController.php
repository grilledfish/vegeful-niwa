<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupplierRequest;
use App\Http\Requests\UpdateSupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Supplier::class);
        $input = $request->validate(['active' => ['sometimes', 'in:0,1,all'], 'code' => ['sometimes', 'string', 'max:30'], 'name' => ['sometimes', 'string', 'max:160'], 'sort' => ['sometimes', 'in:supplier_code,name,contact_name,active,created_at'], 'direction' => ['sometimes', 'in:asc,desc'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = Supplier::query();
        if (($input['active'] ?? '1') !== 'all') {
            $query->where('active', ($input['active'] ?? '1') === '1');
        }
        if (isset($input['code'])) {
            $query->whereRaw('LOWER(supplier_code) LIKE ?', ['%'.mb_strtolower($input['code']).'%']);
        }
        if (isset($input['name'])) {
            $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($input['name']).'%']);
        }

        return SupplierResource::collection($query->orderBy($input['sort'] ?? 'supplier_code', $input['direction'] ?? 'asc')->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function store(StoreSupplierRequest $request): SupplierResource
    {
        Gate::authorize('create', Supplier::class);

        return new SupplierResource(Supplier::query()->create($request->validated()));
    }

    public function show(Supplier $supplier): SupplierResource
    {
        Gate::authorize('view', $supplier);

        return new SupplierResource($supplier);
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): SupplierResource
    {
        Gate::authorize('update', $supplier);
        $supplier->update($request->validated());

        return new SupplierResource($supplier->refresh());
    }
}
