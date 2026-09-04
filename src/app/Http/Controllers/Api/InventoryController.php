<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\StockMovementResource;
use App\Models\Ingredient;
use App\Models\Receipt;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Receipt::class);
        $input = $request->validate(['code' => ['sometimes', 'string', 'max:30'], 'name' => ['sometimes', 'string', 'max:120'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = Ingredient::query();
        if (isset($input['code'])) {
            $query->whereRaw('LOWER(ingredient_code) LIKE ?', ['%'.mb_strtolower($input['code']).'%']);
        }
        if (isset($input['name'])) {
            $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($input['name']).'%']);
        }
        $page = $query->orderBy('ingredient_code')->paginate($input['per_page'] ?? 20)->withQueryString();
        $movements = StockMovement::query()->whereIn('ingredient_id', $page->getCollection()->pluck('id'))->get()->groupBy('ingredient_id');
        $page->setCollection($page->getCollection()->map(function (Ingredient $ingredient) use ($movements): array {
            $stock = ($movements->get($ingredient->id) ?? collect())->reduce(fn (string $sum, StockMovement $movement): string => bcadd($sum, $movement->quantity, 3), '0.000');

            return ['ingredient_id' => $ingredient->id, 'ingredient_code' => $ingredient->ingredient_code, 'name' => $ingredient->name, 'base_unit' => $ingredient->base_unit, 'current_stock' => $stock, 'moving_avg_cost' => $ingredient->moving_avg_cost, 'active' => $ingredient->active];
        }));

        return response()->json($page);
    }

    public function movements(Request $request, Ingredient $ingredient)
    {
        Gate::authorize('viewAny', Receipt::class);

        return StockMovementResource::collection(StockMovement::query()->where('ingredient_id', $ingredient->id)->orderByDesc('occurred_at')->orderByDesc('id')->paginate(min(max($request->integer('per_page', 20), 1), 100)));
    }
}
