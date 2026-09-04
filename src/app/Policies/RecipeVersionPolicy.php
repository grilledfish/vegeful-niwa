<?php

namespace App\Policies;

use App\Models\RecipeVersion;
use App\Models\User;

class RecipeVersionPolicy
{
    public function view(User $user, RecipeVersion $version): bool
    {
        return $user->can('view', $version->recipe);
    }

    public function create(User $user, RecipeVersion $version): bool
    {
        return $user->can('update', $version->recipe);
    }

    public function update(User $user, RecipeVersion $version): bool
    {
        return $user->can('update', $version->recipe);
    }

    public function publish(User $user, RecipeVersion $version): bool
    {
        return $user->can('update', $version->recipe);
    }
}
