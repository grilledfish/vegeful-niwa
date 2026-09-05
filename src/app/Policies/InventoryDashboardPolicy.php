<?php

namespace App\Policies;

use App\Models\User;

class InventoryDashboardPolicy
{
    public function view(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']);
    }
}
