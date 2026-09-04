<?php

namespace App\Models;

use Database\Factories\IngredientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['ingredient_code', 'name', 'base_unit', 'standard_cost', 'moving_avg_cost', 'minimum_stock', 'safety_stock', 'active'])]
class Ingredient extends Model
{
    /** @use HasFactory<IngredientFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'standard_cost' => 'decimal:4', 'moving_avg_cost' => 'decimal:4',
            'minimum_stock' => 'decimal:3', 'safety_stock' => 'decimal:3', 'active' => 'boolean',
        ];
    }
}
