<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_order_id', 'product_recipe_offering_id', 'product_id', 'recipe_version_id', 'recipe_market_listing_id', 'quantity', 'unit_price', 'amount', 'cost_amount', 'gross_profit', 'tax_rate', 'product_snapshot_json', 'recipe_snapshot_json', 'market_snapshot_json', 'material_snapshot_json', 'allergen_snapshot_json'])]
class CustomerOrderItem extends Model
{
    public function customerOrder(): BelongsTo
    {
        return $this->belongsTo(CustomerOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function recipeVersion(): BelongsTo
    {
        return $this->belongsTo(RecipeVersion::class);
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2', 'cost_amount' => 'decimal:2', 'gross_profit' => 'decimal:2', 'tax_rate' => 'decimal:4', 'product_snapshot_json' => 'array', 'recipe_snapshot_json' => 'array', 'market_snapshot_json' => 'array', 'material_snapshot_json' => 'array', 'allergen_snapshot_json' => 'array'];
    }
}
