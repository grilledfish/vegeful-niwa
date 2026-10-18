<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_setting_id', 'supplier_id', 'ingredient_id', 'observed_stock_quantity', 'forecast_demand_quantity', 'safety_stock_quantity', 'unreceived_quantity', 'coverage_days', 'order_unit_type', 'units_per_case', 'raw_recommended_quantity', 'recommended_order_quantity', 'recommended_order_units', 'actual_order_quantity', 'estimated_unit_price', 'difference_reason', 'forecast_run_id', 'forecast_rule_version', 'forecast_conversion_snapshot', 'forecast_source', 'forecast_fallback_reason'])]
class OrderRecommendationItem extends Model
{
    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(OrderRecommendation::class, 'order_recommendation_id');
    }

    public function orderSetting(): BelongsTo
    {
        return $this->belongsTo(SupplierIngredientOrderSetting::class, 'order_setting_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    protected function casts(): array
    {
        return [
            'observed_stock_quantity' => 'decimal:3', 'forecast_demand_quantity' => 'decimal:3',
            'safety_stock_quantity' => 'decimal:3', 'unreceived_quantity' => 'decimal:3',
            'coverage_days' => 'decimal:3', 'units_per_case' => 'decimal:3',
            'raw_recommended_quantity' => 'decimal:3', 'recommended_order_quantity' => 'decimal:3',
            'recommended_order_units' => 'decimal:3', 'actual_order_quantity' => 'decimal:3',
            'estimated_unit_price' => 'decimal:4',
            'forecast_conversion_snapshot' => 'array',
        ];
    }
}
