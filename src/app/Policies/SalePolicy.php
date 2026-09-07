<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'INPUT', 'REVIEWER']);
    }

    public function view(User $user, Sale $sale): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'INPUT']);
    }

    public function update(User $user, Sale $sale): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Sale $sale): bool
    {
        return $this->create($user);
    }

    public function confirm(User $user, Sale $sale): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER']);
    }

    public function reverse(User $user, Sale $sale): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER']);
    }
}
