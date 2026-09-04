<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_code', 'name', 'category_code', 'standard_recipe_id', 'selling_price', 'tax_rate', 'active'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    public function standardRecipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class, 'standard_recipe_id');
    }

    protected function casts(): array
    {
        return ['selling_price' => 'decimal:2', 'tax_rate' => 'decimal:4', 'active' => 'boolean'];
    }
}
