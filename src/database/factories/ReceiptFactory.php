<?php

namespace Database\Factories;

use App\Enums\PurchaseStatus;
use App\Enums\ReceiptStatus;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Receipt> */
class ReceiptFactory extends Factory
{
    public function definition(): array
    {
        return ['receipt_no' => fake()->unique()->bothify('RC-########'), 'purchase_id' => Purchase::factory()->state(['status' => PurchaseStatus::Ordered]), 'status' => ReceiptStatus::Draft, 'received_at' => now(), 'business_date' => now()->toDateString(), 'remarks' => null, 'received_by' => User::factory()];
    }
}
