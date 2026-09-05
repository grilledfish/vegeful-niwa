<?php

namespace App\Policies;

use App\Models\Purchase;
use App\Models\User;

class PurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']);
    }

    public function view(User $user, Purchase $purchase): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'BUYER', 'INPUT']);
    }

    public function update(User $user, Purchase $purchase): bool
    {
        return $user->hasAnyRole(['ADMIN', 'BUYER', 'INPUT']);
    }

    public function confirm(User $user, Purchase $purchase): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }

    public function order(User $user, Purchase $purchase): bool
    {
        return $this->confirm($user, $purchase);
    }

    public function cancel(User $user, Purchase $purchase): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }
}
