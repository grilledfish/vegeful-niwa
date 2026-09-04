<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecipeVersionItem> */
class RecipeVersionItemFactory extends Factory
{
    public function definition(): array
    {
        return ['recipe_version_id' => RecipeVersion::factory(), 'ingredient_id' => Ingredient::factory(), 'quantity' => '100.000', 'sort_order' => 1];
    }
}
