<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\SaleItem;
use App\Models\SaleItemCost;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SaleItemCost> */
class SaleItemCostFactory extends Factory
{
    public function definition(): array
    {
        return ['sale_item_id' => SaleItem::factory(), 'ingredient_id' => Ingredient::factory(), 'recipe_version_item_id' => null, 'quantity' => '1.000', 'unit_cost' => '100.0000', 'cost' => '100.00'];
    }
}
