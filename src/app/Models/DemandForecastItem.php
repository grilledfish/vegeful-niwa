<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['run_id', 'product_id', 'status', 'sample_count', 'base_quantity', 'correction_factor', 'corrected_quantity', 'forecast_quantity', 'reason', 'evidence_snapshot_json'])]
class DemandForecastItem extends Model
{
    protected function casts(): array
    {
        return ['base_quantity' => 'decimal:3', 'correction_factor' => 'decimal:6', 'corrected_quantity' => 'decimal:3', 'forecast_quantity' => 'decimal:3', 'evidence_snapshot_json' => 'array'];
    }
}
