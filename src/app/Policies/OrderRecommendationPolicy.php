<?php

namespace App\Policies;

use App\Models\OrderRecommendation;
use App\Models\User;

class OrderRecommendationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']);
    }

    public function view(User $user, OrderRecommendation $recommendation): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'INPUT']);
    }

    public function update(User $user, OrderRecommendation $recommendation): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }

    public function approve(User $user, OrderRecommendation $recommendation): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }

    public function reject(User $user, OrderRecommendation $recommendation): bool
    {
        return $this->approve($user, $recommendation);
    }
}
