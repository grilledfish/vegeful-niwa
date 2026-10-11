<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['store_id', 'business_date', 'weekday', 'record_type', 'weather_code', 'minimum_temperature_c', 'maximum_temperature_c', 'season_code', 'event_code', 'event_note', 'promotion_flag', 'source', 'created_by', 'updated_by'])]
class DemandFactorCalendarEntry extends Model
{
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    protected function casts(): array
    {
        return [
            'business_date' => 'date:Y-m-d',
            'weekday' => 'integer',
            'minimum_temperature_c' => 'decimal:2',
            'maximum_temperature_c' => 'decimal:2',
            'promotion_flag' => 'boolean',
        ];
    }
}
