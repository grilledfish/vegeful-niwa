<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['run_id', 'product_id', 'base_quantity', 'factor_multiplier', 'forecast_quantity', 'adopted_quantity', 'adjustment_reason', 'result_status', 'result_reason', 'input_snapshot'])]
class DemandForecastItem extends Model
{
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(DemandForecastRun::class, 'run_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(DemandForecastEvaluation::class, 'forecast_item_id');
    }

    protected function casts(): array
    {
        return ['base_quantity' => 'decimal:3', 'factor_multiplier' => 'decimal:4', 'forecast_quantity' => 'decimal:3', 'adopted_quantity' => 'decimal:3', 'input_snapshot' => 'array'];
    }
}
