<?php

namespace App\Models;

use Database\Factories\IngredientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['ingredient_code', 'name', 'base_unit', 'standard_cost', 'moving_avg_cost', 'minimum_stock', 'safety_stock', 'active'])]
class Ingredient extends Model
{
    /** @use HasFactory<IngredientFactory> */
    use HasFactory;

    public function scopeSearch(Builder $query, array $filters): Builder
    {
        return $query
            ->when(isset($filters['code']), fn (Builder $query) => $query->whereLike('ingredient_code', '%'.$filters['code'].'%'))
            ->when(isset($filters['name']), fn (Builder $query) => $query->whereLike('name', '%'.$filters['name'].'%'));
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query->search($filters)
            ->when(($filters['active'] ?? '1') !== 'all', fn (Builder $query) => $query->where('active', ($filters['active'] ?? '1') === '1'));
    }

    public function saleItemCosts(): HasMany
    {
        return $this->hasMany(SaleItemCost::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function supplierOrderSettings(): HasMany
    {
        return $this->hasMany(SupplierIngredientOrderSetting::class);
    }

    protected function casts(): array
    {
        return [
            'standard_cost' => 'decimal:4', 'moving_avg_cost' => 'decimal:4',
            'minimum_stock' => 'decimal:3', 'safety_stock' => 'decimal:3', 'active' => 'boolean',
        ];
    }
}
