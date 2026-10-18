<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['store_id', 'business_date', 'data_type', 'weekday', 'weather_code', 'min_temperature', 'max_temperature', 'season_code', 'event_code', 'event_note', 'promotion', 'source', 'created_by'])]
class DemandFactor extends Model
{
    protected function casts(): array
    {
        return ['business_date' => 'date', 'min_temperature' => 'decimal:2', 'max_temperature' => 'decimal:2', 'promotion' => 'boolean'];
    }
}
