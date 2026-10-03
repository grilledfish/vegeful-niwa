<?php

namespace App\Models;

use App\Enums\PurchaseStatus;
use App\Enums\PurchaseSourceType;
use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['purchase_no', 'supplier_id', 'purchase_date', 'expected_date', 'status', 'source_type', 'ordered_at', 'purchased_at', 'total_amount', 'remarks', 'direct_purchase_reason', 'created_by', 'confirmed_by', 'confirmed_at', 'cancelled_by', 'cancelled_at', 'cancellation_reason'])]
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory;

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when(isset($filters['purchase_no']), fn (Builder $query) => $query->whereLike('purchase_no', '%'.$filters['purchase_no'].'%'))
            ->when(isset($filters['supplier']), fn (Builder $query) => $query->whereHas('supplier', fn (Builder $supplier) => $supplier
                ->whereLike('name', '%'.$filters['supplier'].'%')
                ->orWhereLike('supplier_code', '%'.$filters['supplier'].'%')))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['source_type']), fn (Builder $query) => $query->where('source_type', $filters['source_type']))
            ->when(isset($filters['purchase_date_from']), fn (Builder $query) => $query->whereDate('purchase_date', '>=', $filters['purchase_date_from']))
            ->when(isset($filters['purchase_date_to']), fn (Builder $query) => $query->whereDate('purchase_date', '<=', $filters['purchase_date_to']))
            ->when(isset($filters['expected_date_from']), fn (Builder $query) => $query->whereDate('expected_date', '>=', $filters['expected_date_from']))
            ->when(isset($filters['expected_date_to']), fn (Builder $query) => $query->whereDate('expected_date', '<=', $filters['expected_date_to']));
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function orderRecommendations(): BelongsToMany
    {
        return $this->belongsToMany(OrderRecommendation::class, 'order_recommendation_purchases');
    }

    public function faxDocument(): HasOne
    {
        return $this->hasOne(PurchaseFaxDocument::class);
    }

    protected function casts(): array
    {
        return ['purchase_date' => 'date', 'expected_date' => 'date', 'status' => PurchaseStatus::class, 'source_type' => PurchaseSourceType::class, 'total_amount' => 'decimal:2', 'ordered_at' => 'datetime', 'purchased_at' => 'datetime', 'confirmed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
