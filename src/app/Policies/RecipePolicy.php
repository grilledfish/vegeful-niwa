<?php

namespace App\Policies;

use App\Enums\RecipeType;
use App\Models\Recipe;
use App\Models\User;

class RecipePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Recipe $recipe): bool
    {
        return $recipe->type === RecipeType::Standard || $recipe->owner_user_id === $user->id || $user->hasAnyRole(['ADMIN', 'OWNER']);
    }

    public function create(User $user, string $type): bool
    {
        return $type === RecipeType::My->value || ($type === RecipeType::Standard->value && $user->hasAnyRole(['ADMIN', 'OWNER']));
    }

    public function update(User $user, Recipe $recipe): bool
    {
        return $recipe->type === RecipeType::Standard
            ? $user->hasAnyRole(['ADMIN', 'OWNER'])
            : $recipe->owner_user_id === $user->id;
    }

    public function delete(User $user, Recipe $recipe): bool
    {
        return $this->update($user, $recipe);
    }

    public function duplicate(User $user, Recipe $recipe): bool
    {
        return $this->view($user, $recipe);
    }
}
