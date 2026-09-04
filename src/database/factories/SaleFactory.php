<?php

namespace Database\Factories;

use App\Enums\SaleStatus;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Sale> */
class SaleFactory extends Factory
{
    public function definition(): array
    {
        return ['sold_at' => now(), 'status' => SaleStatus::Draft, 'note' => null, 'created_by' => User::factory(), 'confirmed_at' => null, 'confirmed_by' => null];
    }
}
