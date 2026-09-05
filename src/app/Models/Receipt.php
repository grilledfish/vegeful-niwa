<?php

namespace App\Models;

use App\Enums\ReceiptStatus;
use Database\Factories\ReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['receipt_no', 'purchase_id', 'status', 'received_at', 'business_date', 'remarks', 'received_by', 'confirmed_by', 'confirmed_at', 'cancelled_by', 'cancelled_at', 'cancellation_reason'])]
class Receipt extends Model
{
    /** @use HasFactory<ReceiptFactory> */
    use HasFactory;

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when(isset($filters['receipt_no']), fn (Builder $query) => $query->whereLike('receipt_no', '%'.$filters['receipt_no'].'%'))
            ->when(isset($filters['purchase_no']), fn (Builder $query) => $query->whereHas('purchase', fn (Builder $purchase) => $purchase->whereLike('purchase_no', '%'.$filters['purchase_no'].'%')))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['business_date_from']), fn (Builder $query) => $query->whereDate('business_date', '>=', $filters['business_date_from']))
            ->when(isset($filters['business_date_to']), fn (Builder $query) => $query->whereDate('business_date', '<=', $filters['business_date_to']));
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReceiptItem::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    protected function casts(): array
    {
        return ['status' => ReceiptStatus::class, 'received_at' => 'datetime', 'business_date' => 'date', 'confirmed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
