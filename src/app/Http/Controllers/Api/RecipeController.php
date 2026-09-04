<?php

namespace App\Http\Controllers\Api;

use App\Enums\RecipeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\DuplicateRecipeRequest;
use App\Http\Requests\StoreRecipeRequest;
use App\Http\Requests\UpdateRecipeRequest;
use App\Http\Resources\RecipeResource;
use App\Models\Recipe;
use App\Services\RecipeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RecipeController extends Controller
{
    public function __construct(private readonly RecipeService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Recipe::class);
        $input = $request->validate(['type' => ['sometimes', 'in:STANDARD,MY'], 'name' => ['sometimes', 'string', 'max:120'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $user = $request->user();
        $query = Recipe::query()->with(['owner', 'activeVersion'])->where(function ($query) use ($user): void {
            $query->where('type', RecipeType::Standard)->orWhere('owner_user_id', $user->id);
            if ($user->hasAnyRole(['ADMIN', 'OWNER'])) {
                $query->orWhere('type', RecipeType::My);
            }
        });
        if (isset($input['type'])) {
            $query->where('type', $input['type']);
        }
        if (isset($input['name'])) {
            $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($input['name']).'%']);
        }

        return RecipeResource::collection($query->orderByDesc('updated_at')->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function store(StoreRecipeRequest $request): RecipeResource
    {
        $data = $request->validated();
        Gate::authorize('create', [Recipe::class, $data['type']]);

        return new RecipeResource($this->service->createRecipe($data, $request->user()));
    }

    public function show(Recipe $recipe): RecipeResource
    {
        Gate::authorize('view', $recipe);

        return new RecipeResource($recipe->load(['owner', 'createdBy', 'activeVersion.items.ingredient', 'versions' => fn ($query) => $query->orderByDesc('version_no'), 'versions.items.ingredient', 'versions.createdBy']));
    }

    public function update(UpdateRecipeRequest $request, Recipe $recipe): RecipeResource
    {
        Gate::authorize('update', $recipe);

        return new RecipeResource($this->service->updateRecipe($recipe, $request->validated()));
    }

    public function destroy(Recipe $recipe)
    {
        Gate::authorize('delete', $recipe);
        $this->service->deleteRecipe($recipe);

        return response()->noContent();
    }

    public function duplicate(DuplicateRecipeRequest $request, Recipe $recipe): RecipeResource
    {
        Gate::authorize('duplicate', $recipe);

        return new RecipeResource($this->service->duplicateRecipe($recipe, $request->validated(), $request->user()));
    }
}
