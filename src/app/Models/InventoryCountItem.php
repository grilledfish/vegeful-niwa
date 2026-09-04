<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['inventory_count_id', 'ingredient_id', 'theoretical_quantity', 'actual_quantity', 'difference_quantity', 'unit'])]
class InventoryCountItem extends Model
{
    public function inventoryCount(): BelongsTo
    {
        return $this->belongsTo(InventoryCount::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    protected function casts(): array
    {
        return ['theoretical_quantity' => 'decimal:3', 'actual_quantity' => 'decimal:3', 'difference_quantity' => 'decimal:3'];
    }
}
