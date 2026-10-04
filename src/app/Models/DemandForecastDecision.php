<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['forecast_item_id', 'revision', 'adopted_quantity', 'reason', 'decided_by', 'decided_at'])]
class DemandForecastDecision extends Model
{
    protected function casts(): array
    {
        return ['adopted_quantity' => 'decimal:3', 'decided_at' => 'datetime'];
    }
}
