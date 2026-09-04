<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['adjustment_no', 'ingredient_id', 'quantity', 'business_date', 'occurred_at', 'reason', 'remarks', 'created_by', 'confirmed_by', 'confirmed_at'])]
class InventoryAdjustment extends Model
{
    use HasFactory;

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'business_date' => 'date', 'occurred_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }
}
