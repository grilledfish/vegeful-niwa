<?php

namespace App\Models;

use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['supplier_code', 'name', 'contact_name', 'telephone', 'fax_number', 'email', 'active'])]
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when(($filters['active'] ?? '1') !== 'all', fn (Builder $query) => $query->where('active', ($filters['active'] ?? '1') === '1'))
            ->when(isset($filters['code']), fn (Builder $query) => $query->whereLike('supplier_code', '%'.$filters['code'].'%'))
            ->when(isset($filters['name']), fn (Builder $query) => $query->whereLike('name', '%'.$filters['name'].'%'));
    }

    public function ingredientOrderSettings(): HasMany
    {
        return $this->hasMany(SupplierIngredientOrderSetting::class);
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
