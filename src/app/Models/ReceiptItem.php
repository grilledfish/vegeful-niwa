<?php

namespace App\Models;

use App\Enums\InspectionLossReason;
use Database\Factories\ReceiptItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['receipt_id', 'purchase_item_id', 'ingredient_id', 'quantity', 'unit', 'unit_cost', 'inspection_loss_quantity', 'inspection_loss_reason', 'inspection_loss_note'])]
class ReceiptItem extends Model
{
    /** @use HasFactory<ReceiptItemFactory> */
    use HasFactory;

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:4', 'inspection_loss_quantity' => 'decimal:3', 'inspection_loss_reason' => InspectionLossReason::class];
    }
}
