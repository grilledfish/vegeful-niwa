<?php

namespace App\Models;

use Database\Factories\SaleItemCostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sale_item_id', 'ingredient_id', 'recipe_version_item_id', 'quantity', 'unit_cost', 'cost'])]
class SaleItemCost extends Model
{
    /** @use HasFactory<SaleItemCostFactory> */
    use HasFactory;

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function recipeVersionItem(): BelongsTo
    {
        return $this->belongsTo(RecipeVersionItem::class);
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:4', 'cost' => 'decimal:2'];
    }
}
