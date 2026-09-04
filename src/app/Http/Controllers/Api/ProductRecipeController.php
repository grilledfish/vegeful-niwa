<?php

namespace App\Http\Controllers\Api;

use App\Enums\RecipeType;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Recipe;
use Illuminate\Support\Facades\Gate;

class ProductRecipeController extends Controller
{
    public function index()
    {
        Gate::authorize('viewAny', Product::class);

        return response()->json(['data' => Recipe::query()
            ->where('type', RecipeType::Standard)
            ->whereHas('activeVersion')
            ->with('activeVersion:id,recipe_id,version_no')
            ->orderBy('name')
            ->get()
            ->map(fn (Recipe $recipe): array => [
                'id' => $recipe->id,
                'name' => $recipe->name,
                'active_version_id' => $recipe->activeVersion->id,
                'active_version_no' => $recipe->activeVersion->version_no,
            ]),
        ]);
    }
}
