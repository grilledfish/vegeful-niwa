<?php

namespace App\Policies;

use App\Models\RecipeMarketListing;
use App\Models\User;

class RecipeMarketListingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function marketOperate(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'REVIEWER']);
    }

    public function view(User $user, RecipeMarketListing $listing): bool
    {
        return $this->isPublic($listing) || $this->isOwnerOrManager($user, $listing) || ($user->hasRole('REVIEWER') && $listing->reviews()->exists());
    }

    public function create(User $user): bool
    {
        return $user->status->value === 'ACTIVE';
    }

    public function update(User $user, RecipeMarketListing $listing): bool
    {
        return $this->isOwnerOrManager($user, $listing) && ! in_array($listing->status, ['PUBLIC', 'PUBLISHED', 'SUSPENDED', 'ARCHIVED'], true);
    }

    public function submit(User $user, RecipeMarketListing $listing): bool
    {
        return $this->isOwnerOrManager($user, $listing);
    }

    public function review(User $user, RecipeMarketListing $listing): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'REVIEWER']) && ! ($listing->owner_user_id === $user->id);
    }

    public function publish(User $user, RecipeMarketListing $listing): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER']) || ($listing->owner_user_id === $user->id && in_array($listing->status, ['PRIVATE', 'LINK'], true));
    }

    public function unpublish(User $user, RecipeMarketListing $listing): bool
    {
        return $this->isOwnerOrManager($user, $listing);
    }

    public function suspend(User $user, RecipeMarketListing $listing): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'REVIEWER']);
    }

    public function archive(User $user, RecipeMarketListing $listing): bool
    {
        return $this->isOwnerOrManager($user, $listing);
    }

    private function isPublic(RecipeMarketListing $listing): bool
    {
        return in_array($listing->status, ['PUBLIC', 'PUBLISHED'], true) && $listing->owner?->status?->value === 'ACTIVE';
    }

    private function isOwnerOrManager(User $user, RecipeMarketListing $listing): bool
    {
        return $listing->owner_user_id === $user->id || $user->hasAnyRole(['ADMIN', 'OWNER']);
    }
}
