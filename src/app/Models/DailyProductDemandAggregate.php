<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['store_id', 'product_id', 'business_date', 'weekday', 'month', 'sold_quantity', 'data_status', 'season_code', 'weather_code', 'temperature_band', 'event_code', 'promotion_flag', 'aggregated_at', 'range_start', 'range_end'])]
class DailyProductDemandAggregate extends Model
{
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    protected function casts(): array
    {
        return ['business_date' => 'date:Y-m-d', 'sold_quantity' => 'decimal:3', 'promotion_flag' => 'boolean', 'aggregated_at' => 'datetime', 'range_start' => 'date:Y-m-d', 'range_end' => 'date:Y-m-d'];
    }
}
