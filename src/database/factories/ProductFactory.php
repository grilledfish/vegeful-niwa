<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return ['product_code' => fake()->unique()->bothify('PRD-####'), 'name' => fake()->words(2, true), 'category_code' => 'SMOOTHIE', 'selling_price' => '650.00', 'tax_rate' => '0.0800', 'active' => true];
    }
}
