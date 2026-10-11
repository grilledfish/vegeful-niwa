<?php

namespace App\Policies;

use App\Models\SupplierIngredientOrderSetting;
use App\Models\User;

class SupplierIngredientOrderSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']);
    }

    public function view(User $user, SupplierIngredientOrderSetting $setting): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']);
    }

    public function update(User $user, SupplierIngredientOrderSetting $setting): bool
    {
        return $this->create($user);
    }
}
