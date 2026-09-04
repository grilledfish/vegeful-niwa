<?php

namespace Database\Factories;

use App\Models\PurchaseItem;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReceiptItem> */
class ReceiptItemFactory extends Factory
{
    public function definition(): array
    {
        $purchaseItem = PurchaseItem::factory()->create();

        return ['receipt_id' => Receipt::factory()->state(['purchase_id' => $purchaseItem->purchase_id]), 'purchase_item_id' => $purchaseItem->id, 'ingredient_id' => $purchaseItem->ingredient_id, 'quantity' => '1.000', 'unit' => $purchaseItem->ingredient->base_unit, 'unit_cost' => '10.0000'];
    }
}
