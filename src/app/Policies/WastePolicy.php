<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Waste;

class WastePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']);
    }

    public function view(User $user, Waste $waste): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'BUYER', 'INPUT']);
    }

    public function update(User $user, Waste $waste): bool
    {
        return $user->hasAnyRole(['ADMIN', 'BUYER', 'INPUT']);
    }

    public function confirm(User $user, Waste $waste): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }

    public function cancel(User $user, Waste $waste): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER']);
    }

    public function reverse(User $user, Waste $waste): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER']);
    }
}
