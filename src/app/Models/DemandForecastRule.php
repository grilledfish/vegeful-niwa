<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['version', 'name', 'lookback_days', 'recent_sample_count', 'minimum_sample_count', 'coefficients_json', 'status', 'approved_by', 'approved_at'])]
class DemandForecastRule extends Model
{
    protected function casts(): array
    {
        return ['lookback_days' => 'integer', 'recent_sample_count' => 'integer', 'minimum_sample_count' => 'integer', 'coefficients_json' => 'array', 'approved_at' => 'datetime'];
    }
}
