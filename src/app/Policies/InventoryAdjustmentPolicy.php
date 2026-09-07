<?php

namespace App\Policies;

use App\Models\InventoryAdjustment;
use App\Models\User;

class InventoryAdjustmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'REVIEWER']);
    }

    public function view(User $user, InventoryAdjustment $adjustment): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER']);
    }

    public function reverse(User $user, InventoryAdjustment $adjustment): bool
    {
        return $user->hasRole('ADMIN');
    }
}
