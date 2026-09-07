<?php

namespace App\Policies;

use App\Models\Receipt;
use App\Models\User;

class ReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']);
    }

    public function view(User $user, Receipt $receipt): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'BUYER', 'INPUT']);
    }

    public function update(User $user, Receipt $receipt): bool
    {
        return $user->hasAnyRole(['ADMIN', 'BUYER', 'INPUT']);
    }

    public function confirm(User $user, Receipt $receipt): bool
    {
        return $user->hasAnyRole(['ADMIN', 'BUYER', 'INPUT']);
    }

    public function cancel(User $user, Receipt $receipt): bool
    {
        return $user->hasAnyRole(['ADMIN', 'BUYER']);
    }

    public function reverse(User $user, Receipt $receipt): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }
}
