<?php

namespace App\Models;

use App\Enums\ReceiptStatus;
use Database\Factories\PurchaseItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['purchase_id', 'ingredient_id', 'ordered_quantity', 'unit_price', 'amount', 'received_quantity'])]
class PurchaseItem extends Model
{
    /** @use HasFactory<PurchaseItemFactory> */
    use HasFactory;

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function receiptItems(): HasMany
    {
        return $this->hasMany(ReceiptItem::class);
    }

    public function scopeWithConfirmedInspectionLoss(Builder $query): Builder
    {
        return $query->withSum(['receiptItems as confirmed_inspection_loss_quantity' => fn (Builder $receiptItems) => $receiptItems->whereHas('receipt', fn (Builder $receipt) => $receipt->where('status', ReceiptStatus::Confirmed))], 'inspection_loss_quantity');
    }

    protected function casts(): array
    {
        return ['ordered_quantity' => 'decimal:3', 'unit_price' => 'decimal:4', 'amount' => 'decimal:2', 'received_quantity' => 'decimal:3'];
    }
}
