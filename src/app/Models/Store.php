<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'active'])]
class Store extends Model
{
    public function pickupSlots(): HasMany
    {
        return $this->hasMany(PickupSlot::class);
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
