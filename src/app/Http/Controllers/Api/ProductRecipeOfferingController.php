<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductRecipeOffering;
use App\Models\Store;
use App\Services\RecipeMarketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ProductRecipeOfferingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('role.ADMIN');

        return response()->json(['data' => ProductRecipeOffering::query()->with(['store', 'product', 'listing', 'recipeVersion'])->orderBy('id')->get()]);
    }

    public function store(Request $request, RecipeMarketService $market): JsonResponse
    {
        Gate::authorize('role.ADMIN');
        $data = $this->validated($request);
        $this->assertCompatible($data, $market);
        $offering = ProductRecipeOffering::query()->create($data);

        return response()->json(['data' => $offering->load(['store', 'product', 'listing', 'recipeVersion'])], 201);
    }

    public function update(Request $request, ProductRecipeOffering $offering, RecipeMarketService $market): JsonResponse
    {
        Gate::authorize('role.ADMIN');
        $data = $this->validated($request, true);
        $merged = [...$offering->only(['store_id', 'product_id', 'recipe_market_listing_id', 'recipe_version_id', 'active']), ...$data];
        $this->assertCompatible($merged, $market);
        $offering->update($data);

        return response()->json(['data' => $offering->refresh()->load(['store', 'product', 'listing', 'recipeVersion'])]);
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'store_id' => [$required, 'integer', 'exists:stores,id'], 'product_id' => [$required, 'integer', 'exists:products,id'],
            'recipe_market_listing_id' => [$required, 'integer', 'exists:recipe_market_listings,id'], 'recipe_version_id' => [$required, 'integer', 'exists:recipe_versions,id'],
            'active' => [$partial ? 'sometimes' : 'required', 'boolean'],
        ]);
    }

    private function assertCompatible(array $data, RecipeMarketService $market): void
    {
        $listing = $market->publicQuery()->whereKey($data['recipe_market_listing_id'])->first();
        if (! $listing || $listing->recipe_version_id !== (int) $data['recipe_version_id']) {
            throw ValidationException::withMessages(['recipe_market_listing_id' => '公開・審査済みListingとRecipeVersionの対応が不正です。']);
        }
        $product = Product::query()->findOrFail($data['product_id']);
        if (! $product->active || ! Store::query()->whereKey($data['store_id'])->where('active', true)->exists()) {
            throw ValidationException::withMessages(['active' => '有効な店舗・商品だけを提供設定できます。']);
        }
    }
}
