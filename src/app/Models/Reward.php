<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['reward_code', 'name', 'description', 'required_points', 'reward_type', 'status', 'valid_from', 'valid_until'])] class Reward extends Model
{
    public function redemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class);
    }

    protected function casts(): array
    {
        return ['valid_from' => 'datetime', 'valid_until' => 'datetime'];
    }
}
