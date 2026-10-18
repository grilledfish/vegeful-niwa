<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['version', 'reference_weeks', 'minimum_samples', 'coefficients', 'active', 'created_by'])]
class DemandForecastRule extends Model
{
    protected function casts(): array
    {
        return ['coefficients' => 'array', 'active' => 'boolean'];
    }
}
