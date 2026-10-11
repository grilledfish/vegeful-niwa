<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['supplier_id', 'ingredient_id', 'order_unit_type', 'units_per_case', 'minimum_order_quantity', 'order_quantity_increment', 'default_coverage_days', 'active'])]
class SupplierIngredientOrderSetting extends Model
{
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
            'units_per_case' => 'decimal:3',
            'minimum_order_quantity' => 'decimal:3',
            'order_quantity_increment' => 'decimal:3',
            'default_coverage_days' => 'decimal:3',
            'active' => 'boolean',
        ];
    }
}
