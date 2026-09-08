<?php

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustMovingAverageCostRequest;
use App\Http\Requests\StoreIngredientRequest;
use App\Http\Requests\UpdateIngredientRequest;
use App\Http\Resources\IngredientResource;
use App\Models\Ingredient;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class IngredientController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Ingredient::class);
        $input = $request->validate(['active' => ['sometimes', 'in:0,1,all'], 'code' => ['sometimes', 'string', 'max:30'], 'name' => ['sometimes', 'string', 'max:120'], 'sort' => ['sometimes', 'in:ingredient_code,name,base_unit,standard_cost,moving_avg_cost,minimum_stock,safety_stock,active,created_at'], 'direction' => ['sometimes', 'in:asc,desc'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = Ingredient::query()->filter($input);

        return IngredientResource::collection($query->orderBy($input['sort'] ?? 'ingredient_code', $input['direction'] ?? 'asc')->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function store(StoreIngredientRequest $request): IngredientResource
    {
        Gate::authorize('create', Ingredient::class);

        return new IngredientResource(DB::transaction(function () use ($request): Ingredient {
            $ingredient = Ingredient::query()->create($request->validated());
            app(AuditLogService::class)->record(AuditAction::Create, 'INGREDIENT', $ingredient->id, [], $ingredient->only(['ingredient_code', 'name', 'base_unit', 'standard_cost', 'moving_avg_cost', 'minimum_stock', 'safety_stock', 'active']));

            return $ingredient;
        }));
    }

    public function show(Ingredient $ingredient): IngredientResource
    {
        Gate::authorize('view', $ingredient);

        return new IngredientResource($ingredient);
    }

    public function update(UpdateIngredientRequest $request, Ingredient $ingredient): IngredientResource
    {
        Gate::authorize('update', $ingredient);
        DB::transaction(function () use ($ingredient, $request): void {
            $before = $ingredient->only(['ingredient_code', 'name', 'base_unit', 'standard_cost', 'moving_avg_cost', 'minimum_stock', 'safety_stock', 'active']);
            $ingredient->update($request->validated());
            $after = $ingredient->refresh()->only(array_keys($before));
            $action = array_key_exists('active', $request->validated()) && $before['active'] !== $after['active'] ? ($after['active'] ? AuditAction::Activate : AuditAction::Deactivate) : AuditAction::Update;
            app(AuditLogService::class)->record($action, 'INGREDIENT', $ingredient->id, $before, $after);
        });

        return new IngredientResource($ingredient->refresh());
    }

    public function adjustMovingAverageCost(AdjustMovingAverageCostRequest $request, Ingredient $ingredient): IngredientResource
    {
        Gate::authorize('adjustMovingAverageCost', $ingredient);

        return new IngredientResource(DB::transaction(function () use ($request, $ingredient): Ingredient {
            $locked = Ingredient::query()->lockForUpdate()->findOrFail($ingredient->id);
            $oldCost = (string) $locked->moving_avg_cost;
            $newCost = (string) $request->validated('new_cost');
            $reason = $request->validated('reason');
            $locked->update(['moving_avg_cost' => $newCost]);
            app(AuditLogService::class)->record(
                AuditAction::Adjust,
                'INGREDIENT',
                $locked->id,
                ['ingredient_id' => $locked->id, 'moving_avg_cost' => $oldCost],
                ['ingredient_id' => $locked->id, 'moving_avg_cost' => (string) $locked->refresh()->moving_avg_cost],
                ['reason' => $reason],
                $request->user(),
            );

            return $locked;
        }));
    }
}
