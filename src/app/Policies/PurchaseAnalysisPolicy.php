<?php

namespace App\Policies;

use App\Models\User;

class PurchaseAnalysisPolicy
{
    public function view(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'REVIEWER']);
    }
}
