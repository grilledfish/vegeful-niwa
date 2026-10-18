<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['store_id', 'product_id', 'business_date', 'sold_quantity', 'day_status', 'factor_snapshot', 'aggregated_at'])]
class DailyProductDemand extends Model
{
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    protected function casts(): array
    {
        return ['business_date' => 'date', 'sold_quantity' => 'decimal:3', 'factor_snapshot' => 'array', 'aggregated_at' => 'datetime'];
    }
}
