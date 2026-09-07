<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\RecipeType;
use App\Models\Product;
use App\Models\Recipe;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data): Product {
            $this->validateStandardRecipe($data['standard_recipe_id'] ?? null);

            $product = Product::query()->create($data);
            app(AuditLogService::class)->record(AuditAction::Create, 'PRODUCT', $product->id, [], $product->only(['product_code', 'name', 'category_code', 'selling_price', 'tax_rate', 'active', 'standard_recipe_id']));

            return $this->load($product);
        });
    }

    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data): Product {
            if (array_key_exists('standard_recipe_id', $data)) {
                $this->validateStandardRecipe($data['standard_recipe_id']);
            }
            $before = $product->only(['product_code', 'name', 'category_code', 'selling_price', 'tax_rate', 'active', 'standard_recipe_id']);
            $product->update($data);
            $after = $product->refresh()->only(array_keys($before));
            $action = array_key_exists('active', $data) && $before['active'] !== $after['active'] ? ($after['active'] ? AuditAction::Activate : AuditAction::Deactivate) : AuditAction::Update;
            app(AuditLogService::class)->record($action, 'PRODUCT', $product->id, $before, $after);

            return $this->load($product->refresh());
        });
    }

    public function validateStandardRecipe(?int $recipeId): ?Recipe
    {
        if ($recipeId === null) {
            return null;
        }

        $recipe = Recipe::query()->with('activeVersion')->find($recipeId);
        if (! $recipe) {
            throw ValidationException::withMessages(['standard_recipe_id' => '指定されたレシピは存在しません。']);
        }
        if ($recipe->type !== RecipeType::Standard) {
            throw ValidationException::withMessages(['standard_recipe_id' => 'STANDARDレシピのみ設定できます。']);
        }
        if (! $recipe->activeVersion) {
            throw ValidationException::withMessages(['standard_recipe_id' => 'ACTIVEバージョンがあるレシピを指定してください。']);
        }

        return $recipe;
    }

    private function load(Product $product): Product
    {
        return $product->load('standardRecipe.activeVersion');
    }
}
