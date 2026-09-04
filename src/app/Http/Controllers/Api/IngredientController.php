<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreIngredientRequest;
use App\Http\Requests\UpdateIngredientRequest;
use App\Http\Resources\IngredientResource;
use App\Models\Ingredient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IngredientController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Ingredient::class);
        $input = $request->validate(['active' => ['sometimes', 'in:0,1,all'], 'code' => ['sometimes', 'string', 'max:30'], 'name' => ['sometimes', 'string', 'max:120'], 'sort' => ['sometimes', 'in:ingredient_code,name,base_unit,standard_cost,moving_avg_cost,minimum_stock,safety_stock,active,created_at'], 'direction' => ['sometimes', 'in:asc,desc'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = Ingredient::query();
        if (($input['active'] ?? '1') !== 'all') {
            $query->where('active', ($input['active'] ?? '1') === '1');
        }
        if (isset($input['code'])) {
            $query->whereRaw('LOWER(ingredient_code) LIKE ?', ['%'.mb_strtolower($input['code']).'%']);
        }
        if (isset($input['name'])) {
            $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($input['name']).'%']);
        }

        return IngredientResource::collection($query->orderBy($input['sort'] ?? 'ingredient_code', $input['direction'] ?? 'asc')->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function store(StoreIngredientRequest $request): IngredientResource
    {
        Gate::authorize('create', Ingredient::class);

        return new IngredientResource(Ingredient::query()->create($request->validated()));
    }

    public function show(Ingredient $ingredient): IngredientResource
    {
        Gate::authorize('view', $ingredient);

        return new IngredientResource($ingredient);
    }

    public function update(UpdateIngredientRequest $request, Ingredient $ingredient): IngredientResource
    {
        Gate::authorize('update', $ingredient);
        $ingredient->update($request->validated());

        return new IngredientResource($ingredient->refresh());
    }
}
