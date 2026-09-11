<?php

namespace App\Models;

use App\Enums\RewardRedemptionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'reward_id', 'required_points_snapshot', 'status', 'redeemed_at', 'used_at', 'cancelled_at', 'expires_at'])] class RewardRedemption extends Model
{
    protected function casts(): array
    {
        return ['status' => RewardRedemptionStatus::class, 'redeemed_at' => 'datetime', 'used_at' => 'datetime', 'cancelled_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }
}
