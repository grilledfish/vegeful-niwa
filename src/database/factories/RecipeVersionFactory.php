<?php

namespace Database\Factories;

use App\Enums\RecipeVersionStatus;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecipeVersion> */
class RecipeVersionFactory extends Factory
{
    public function definition(): array
    {
        return ['recipe_id' => Recipe::factory(), 'version_no' => 1, 'status' => RecipeVersionStatus::Draft, 'note' => null, 'published_at' => null, 'created_by' => User::factory()];
    }
}
