<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SaleItem> */
class SaleItemFactory extends Factory
{
    public function definition(): array
    {
        return ['sale_id' => Sale::factory(), 'product_id' => Product::factory(), 'recipe_version_id' => null, 'quantity' => '1.000', 'unit_price' => '650.00', 'amount' => '650.00', 'sort_order' => 1];
    }
}
