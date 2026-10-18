<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['forecast_item_id', 'revision_no', 'actual_quantity', 'signed_error', 'absolute_error', 'error_rate', 'factor_snapshot', 'evaluated_at', 'evaluated_by'])]
class DemandForecastEvaluation extends Model
{
    protected function casts(): array
    {
        return ['actual_quantity' => 'decimal:3', 'signed_error' => 'decimal:3', 'absolute_error' => 'decimal:3', 'error_rate' => 'decimal:4', 'factor_snapshot' => 'array', 'evaluated_at' => 'datetime'];
    }
}
