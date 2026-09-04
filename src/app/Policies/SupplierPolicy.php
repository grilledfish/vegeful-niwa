<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']);
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }
}
