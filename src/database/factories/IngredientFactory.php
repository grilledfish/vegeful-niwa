<?php

namespace Database\Factories;

use App\Models\Ingredient;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Ingredient> */
class IngredientFactory extends Factory
{
    public function definition(): array
    {
        return ['ingredient_code' => fake()->unique()->bothify('ING-####'), 'name' => fake()->word(), 'base_unit' => 'g', 'standard_cost' => '0.1200', 'moving_avg_cost' => '0.1200', 'minimum_stock' => '1000.000', 'safety_stock' => '500.000', 'active' => true];
    }
}
