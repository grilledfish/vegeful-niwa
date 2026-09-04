<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Supplier> */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return ['supplier_code' => fake()->unique()->bothify('SUP-####'), 'name' => fake()->company(), 'contact_name' => fake()->name(), 'telephone' => '000-0000-0000', 'email' => fake()->companyEmail(), 'active' => true];
    }
}
