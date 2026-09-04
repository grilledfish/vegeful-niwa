<?php

namespace Database\Factories;

use App\Enums\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Purchase> */
class PurchaseFactory extends Factory
{
    public function definition(): array
    {
        return ['purchase_no' => fake()->unique()->bothify('PO-########'), 'supplier_id' => Supplier::factory(), 'purchase_date' => now()->toDateString(), 'expected_date' => now()->addDay()->toDateString(), 'status' => PurchaseStatus::Draft, 'total_amount' => '100.00', 'remarks' => null, 'created_by' => User::factory()];
    }
}
