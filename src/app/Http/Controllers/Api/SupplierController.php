<?php

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupplierRequest;
use App\Http\Requests\UpdateSupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Supplier::class);
        $input = $request->validate(['active' => ['sometimes', 'in:0,1,all'], 'code' => ['sometimes', 'string', 'max:30'], 'name' => ['sometimes', 'string', 'max:160'], 'sort' => ['sometimes', 'in:supplier_code,name,contact_name,active,created_at'], 'direction' => ['sometimes', 'in:asc,desc'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = Supplier::query()->filter($input);

        return SupplierResource::collection($query->orderBy($input['sort'] ?? 'supplier_code', $input['direction'] ?? 'asc')->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function store(StoreSupplierRequest $request): SupplierResource
    {
        Gate::authorize('create', Supplier::class);

        return new SupplierResource(DB::transaction(function () use ($request): Supplier {
            $supplier = Supplier::query()->create($request->validated());
            app(AuditLogService::class)->record(AuditAction::Create, 'SUPPLIER', $supplier->id, [], $supplier->only(['supplier_code', 'name', 'contact_name', 'telephone', 'fax_number', 'email', 'active']));

            return $supplier;
        }));
    }

    public function show(Supplier $supplier): SupplierResource
    {
        Gate::authorize('view', $supplier);

        return new SupplierResource($supplier);
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): SupplierResource
    {
        Gate::authorize('update', $supplier);
        DB::transaction(function () use ($supplier, $request): void {
            $before = $supplier->only(['supplier_code', 'name', 'contact_name', 'telephone', 'fax_number', 'email', 'active']);
            $supplier->update($request->validated());
            $after = $supplier->refresh()->only(array_keys($before));
            $action = array_key_exists('active', $request->validated()) && $before['active'] !== $after['active'] ? ($after['active'] ? AuditAction::Activate : AuditAction::Deactivate) : AuditAction::Update;
            app(AuditLogService::class)->record($action, 'SUPPLIER', $supplier->id, $before, $after);
        });

        return new SupplierResource($supplier->refresh());
    }
}
