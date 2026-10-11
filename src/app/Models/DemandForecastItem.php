<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['run_id', 'product_id', 'status', 'sample_count', 'base_quantity', 'correction_factor', 'corrected_quantity', 'forecast_quantity', 'reason', 'evidence_snapshot_json'])]
class DemandForecastItem extends Model
{
    public function run(): BelongsTo
    {
        return $this->belongsTo(DemandForecastRun::class, 'run_id');
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(DemandForecastDecision::class, 'forecast_item_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(DemandForecastEvaluation::class, 'forecast_item_id');
    }

    protected function casts(): array
    {
        return ['base_quantity' => 'decimal:3', 'correction_factor' => 'decimal:6', 'corrected_quantity' => 'decimal:3', 'forecast_quantity' => 'decimal:3', 'evidence_snapshot_json' => 'array'];
    }
}
