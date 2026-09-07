<?php

namespace App\Policies;

use App\Models\InventoryCount;
use App\Models\User;

class InventoryCountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']);
    }

    public function view(User $user, InventoryCount $count): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'BUYER', 'INPUT']);
    }

    public function update(User $user, InventoryCount $count): bool
    {
        return $user->hasAnyRole(['ADMIN', 'BUYER', 'INPUT']);
    }

    public function confirm(User $user, InventoryCount $count): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }

    public function cancel(User $user, InventoryCount $count): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }

    public function reverse(User $user, InventoryCount $count): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER']);
    }
}
