<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRecipeVersionRequest;
use App\Http\Requests\UpdateRecipeVersionRequest;
use App\Http\Resources\RecipeVersionResource;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Services\RecipeVersionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RecipeVersionController extends Controller
{
    public function __construct(private readonly RecipeVersionService $service) {}

    public function index(Recipe $recipe)
    {
        Gate::authorize('view', $recipe);

        return RecipeVersionResource::collection($recipe->versions()->with(['items.ingredient', 'createdBy'])->orderByDesc('version_no')->get());
    }

    public function store(StoreRecipeVersionRequest $request, Recipe $recipe): RecipeVersionResource
    {
        Gate::authorize('update', $recipe);

        return new RecipeVersionResource($this->service->createDraftVersion($recipe, $request->validated(), $request->user()));
    }

    public function show(RecipeVersion $recipeVersion): RecipeVersionResource
    {
        Gate::authorize('view', $recipeVersion);

        return new RecipeVersionResource($recipeVersion->load(['recipe.owner', 'items.ingredient', 'createdBy']));
    }

    public function update(UpdateRecipeVersionRequest $request, RecipeVersion $recipeVersion): RecipeVersionResource
    {
        Gate::authorize('update', $recipeVersion);

        return new RecipeVersionResource($this->service->updateVersion($recipeVersion, $request->validated()));
    }

    public function publish(Request $request, RecipeVersion $recipeVersion): RecipeVersionResource
    {
        Gate::authorize('publish', $recipeVersion);

        return new RecipeVersionResource($this->service->publishVersion($recipeVersion));
    }
}
