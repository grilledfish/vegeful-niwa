<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['forecast_item_id', 'decision_id', 'revision', 'input_hash', 'current', 'system_forecast_quantity', 'adopted_quantity', 'actual_quantity', 'signed_error', 'absolute_error', 'error_rate', 'system_signed_error', 'system_absolute_error', 'system_error_rate', 'context_snapshot_json', 'evaluated_at'])]
class DemandForecastEvaluation extends Model
{
    public function item(): BelongsTo
    {
        return $this->belongsTo(DemandForecastItem::class, 'forecast_item_id');
    }

    protected function casts(): array
    {
        return ['current' => 'boolean', 'system_forecast_quantity' => 'decimal:3', 'adopted_quantity' => 'decimal:3', 'actual_quantity' => 'decimal:3', 'signed_error' => 'decimal:3', 'absolute_error' => 'decimal:3', 'error_rate' => 'decimal:6', 'system_signed_error' => 'decimal:3', 'system_absolute_error' => 'decimal:3', 'system_error_rate' => 'decimal:6', 'context_snapshot_json' => 'array', 'evaluated_at' => 'datetime'];
    }
}
