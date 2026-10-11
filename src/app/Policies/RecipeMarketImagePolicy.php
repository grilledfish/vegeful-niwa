<?php

namespace App\Policies;

use App\Models\RecipeMarketImage;
use App\Models\User;

class RecipeMarketImagePolicy
{
    public function viewImage(User $user, RecipeMarketImage $image): bool
    {
        return $image->listing?->status === 'PUBLIC' || $image->listing?->status === 'LINK' || $image->user_id === $user->id || $user->hasAnyRole(['ADMIN', 'OWNER', 'REVIEWER']);
    }

    public function updateImage(User $user, RecipeMarketImage $image): bool
    {
        return $image->listing?->owner_user_id === $user->id || $user->hasAnyRole(['ADMIN', 'OWNER']);
    }

    public function deleteImage(User $user, RecipeMarketImage $image): bool
    {
        return $image->user_id === $user->id || $user->hasAnyRole(['ADMIN', 'OWNER']);
    }

    public function issueImageUrl(User $user, RecipeMarketImage $image): bool
    {
        return $this->viewImage($user, $image);
    }
}
