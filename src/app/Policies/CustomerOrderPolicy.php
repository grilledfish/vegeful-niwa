<?php

namespace App\Policies;

use App\Models\CustomerOrder;
use App\Models\User;

class CustomerOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['USER', 'ADMIN', 'OWNER']);
    }

    public function view(User $user, CustomerOrder $customerOrder): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER']) || $customerOrder->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['USER', 'ADMIN', 'OWNER']);
    }

    public function fulfill(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER']);
    }
}
