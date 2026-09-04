<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRecipeVersionItemRequest;
use App\Http\Requests\UpdateRecipeVersionItemRequest;
use App\Http\Resources\RecipeVersionItemResource;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Services\RecipeVersionService;
use Illuminate\Support\Facades\Gate;

class RecipeVersionItemController extends Controller
{
    public function __construct(private readonly RecipeVersionService $service) {}

    public function store(StoreRecipeVersionItemRequest $request, RecipeVersion $recipeVersion): RecipeVersionItemResource
    {
        Gate::authorize('update', $recipeVersion);

        return new RecipeVersionItemResource($this->service->addItem($recipeVersion, $request->validated()));
    }

    public function update(UpdateRecipeVersionItemRequest $request, RecipeVersionItem $item): RecipeVersionItemResource
    {
        Gate::authorize('update', $item->recipeVersion);

        return new RecipeVersionItemResource($this->service->updateItem($item, $request->validated()));
    }

    public function destroy(RecipeVersionItem $item)
    {
        Gate::authorize('update', $item->recipeVersion);
        $this->service->deleteItem($item);

        return response()->noContent();
    }
}
