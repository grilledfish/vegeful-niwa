<?php

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupplierIngredientOrderSettingRequest;
use App\Http\Requests\UpdateSupplierIngredientOrderSettingRequest;
use App\Http\Resources\SupplierIngredientOrderSettingResource;
use App\Models\SupplierIngredientOrderSetting;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SupplierIngredientOrderSettingController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', SupplierIngredientOrderSetting::class);
        $input = $request->validate(['supplier_id' => ['sometimes', 'integer'], 'ingredient_id' => ['sometimes', 'integer'], 'active' => ['sometimes', 'boolean']]);
        $query = SupplierIngredientOrderSetting::query()->with(['supplier', 'ingredient']);
        foreach (['supplier_id', 'ingredient_id', 'active'] as $key) {
            $query->when(array_key_exists($key, $input), fn ($q) => $q->where($key, $input[$key]));
        }

        return SupplierIngredientOrderSettingResource::collection($query->orderBy('supplier_id')->orderBy('ingredient_id')->paginate(50));
    }

    public function store(StoreSupplierIngredientOrderSettingRequest $request): SupplierIngredientOrderSettingResource
    {
        Gate::authorize('create', SupplierIngredientOrderSetting::class);
        $setting = DB::transaction(function () use ($request): SupplierIngredientOrderSetting {
            $setting = SupplierIngredientOrderSetting::query()->create($request->validated());
            app(AuditLogService::class)->record(AuditAction::Create, 'SUPPLIER_INGREDIENT_ORDER_SETTING', $setting->id, [], $setting->getAttributes());

            return $setting;
        });

        return new SupplierIngredientOrderSettingResource($setting->refresh()->load(['supplier', 'ingredient']));
    }

    public function show(SupplierIngredientOrderSetting $orderSetting): SupplierIngredientOrderSettingResource
    {
        Gate::authorize('view', $orderSetting);

        return new SupplierIngredientOrderSettingResource($orderSetting->load(['supplier', 'ingredient']));
    }

    public function update(UpdateSupplierIngredientOrderSettingRequest $request, SupplierIngredientOrderSetting $orderSetting): SupplierIngredientOrderSettingResource
    {
        Gate::authorize('update', $orderSetting);
        DB::transaction(function () use ($request, $orderSetting): void {
            $before = $orderSetting->getAttributes();
            $orderSetting->update($request->validated());
            app(AuditLogService::class)->record(AuditAction::Update, 'SUPPLIER_INGREDIENT_ORDER_SETTING', $orderSetting->id, $before, $orderSetting->fresh()->getAttributes());
        });

        return new SupplierIngredientOrderSettingResource($orderSetting->refresh()->load(['supplier', 'ingredient']));
    }
}
