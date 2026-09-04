<?php

namespace Database\Factories;

use App\Enums\RecipeType;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Recipe> */
class RecipeFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->words(3, true), 'description' => fake()->optional()->sentence(), 'type' => RecipeType::Standard, 'owner_user_id' => null, 'created_by' => User::factory()];
    }

    public function my(?User $owner = null): static
    {
        return $this->state(fn () => ['type' => RecipeType::My, 'owner_user_id' => $owner?->id ?? User::factory()]);
    }
}
