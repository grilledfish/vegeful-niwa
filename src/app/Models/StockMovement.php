<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ingredient_id', 'movement_type', 'quantity', 'unit_cost', 'reference_type', 'reference_id', 'reversal_of_stock_movement_id', 'previous_unit_cost', 'resulting_unit_cost', 'occurred_at', 'business_date', 'reason', 'created_by', 'created_at'])]
class StockMovement extends Model
{
    public $timestamps = false;

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function casts(): array
    {
        return ['movement_type' => StockMovementType::class, 'quantity' => 'decimal:3', 'unit_cost' => 'decimal:4', 'previous_unit_cost' => 'decimal:4', 'resulting_unit_cost' => 'decimal:4', 'occurred_at' => 'datetime', 'business_date' => 'date', 'created_at' => 'datetime'];
    }
}
