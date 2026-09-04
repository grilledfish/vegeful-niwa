<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Collection;

class SaleInventoryService
{
    public function fulfill(Sale $sale, Collection $saleItems, User $user): void
    {
        $usage = $this->expandRecipeUsage($saleItems);
        $ingredientIds = $this->aggregateIngredientUsage($usage)->keys()->sort()->values();
        $ingredients = $this->lockIngredients($ingredientIds);

        foreach ($usage as $row) {
            $ingredient = $ingredients->get($row['ingredient_id']);
            $cost = $this->roundMoney(bcmul($row['quantity'], $ingredient->moving_avg_cost, 7));
            $row['sale_item']->costs()->create([
                'ingredient_id' => $ingredient->id,
                'recipe_version_item_id' => $row['recipe_version_item_id'],
                'quantity' => $row['quantity'],
                'unit_cost' => $ingredient->moving_avg_cost,
                'cost' => $cost,
            ]);
            StockMovement::query()->create([
                'ingredient_id' => $ingredient->id,
                'movement_type' => StockMovementType::Sale,
                'quantity' => bcsub('0.000', $row['quantity'], 3),
                'unit_cost' => $ingredient->moving_avg_cost,
                'reference_type' => 'SALE_ITEM',
                'reference_id' => $row['sale_item']->id,
                'occurred_at' => $sale->sold_at,
                'business_date' => $sale->sold_at->copy()->setTimezone('Asia/Tokyo')->toDateString(),
                'reason' => "販売 #{$sale->id} 明細 #{$row['sale_item']->id}",
                'created_by' => $user->id,
                'created_at' => now(),
            ]);
        }
    }

    public function expandRecipeUsage(Collection $saleItems): Collection
    {
        $saleItems->loadMissing('recipeVersion.items');

        return $saleItems->flatMap(function (SaleItem $saleItem): array {
            if ($saleItem->recipeVersion === null) {
                return [];
            }

            return $saleItem->recipeVersion->items->map(fn ($recipeItem): array => [
                'sale_item' => $saleItem,
                'ingredient_id' => $recipeItem->ingredient_id,
                'recipe_version_item_id' => $recipeItem->id,
                'quantity' => $this->roundQuantity(bcmul($saleItem->quantity, $recipeItem->quantity, 6)),
            ])->all();
        })->filter(fn (array $row): bool => bccomp($row['quantity'], '0.000', 3) === 1)->values();
    }

    public function aggregateIngredientUsage(Collection $usage): Collection
    {
        return $usage->groupBy('ingredient_id')->map(fn (Collection $rows): string => $rows->reduce(
            fn (string $sum, array $row): string => bcadd($sum, $row['quantity'], 3),
            '0.000'
        ));
    }

    private function lockIngredients(Collection $ingredientIds): Collection
    {
        if ($ingredientIds->isEmpty()) {
            return collect();
        }

        return Ingredient::query()->whereIn('id', $ingredientIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function roundQuantity(string $value): string
    {
        return bcadd($value, '0.0005', 3);
    }

    private function roundMoney(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }
}
