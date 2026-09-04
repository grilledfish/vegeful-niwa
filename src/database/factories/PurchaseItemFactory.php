<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PurchaseItem> */
class PurchaseItemFactory extends Factory
{
    public function definition(): array
    {
        return ['purchase_id' => Purchase::factory(), 'ingredient_id' => Ingredient::factory(), 'ordered_quantity' => '10.000', 'unit_price' => '10.0000', 'amount' => '100.00', 'received_quantity' => '0.000'];
    }
}
