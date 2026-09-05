<?php

namespace App\Policies;

use App\Models\User;

class ReorderSuggestionPolicy
{
    public function view(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'REVIEWER']);
    }
}
