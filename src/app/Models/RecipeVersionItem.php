<?php

namespace App\Models;

use Database\Factories\RecipeVersionItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['recipe_version_id', 'ingredient_id', 'quantity', 'sort_order'])]
class RecipeVersionItem extends Model
{
    /** @use HasFactory<RecipeVersionItemFactory> */
    use HasFactory;

    public function recipeVersion(): BelongsTo
    {
        return $this->belongsTo(RecipeVersion::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'sort_order' => 'integer'];
    }
}
