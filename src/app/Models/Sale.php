<?php

namespace App\Models;

use App\Enums\SaleStatus;
use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['sold_at', 'status', 'note', 'negative_stock_reason', 'created_by', 'customer_user_id', 'confirmed_at', 'confirmed_by', 'cancelled_by', 'cancelled_at', 'cancellation_reason'])]
class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use HasFactory;

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['sold_at_from']), fn (Builder $query) => $query->where('sold_at', '>=', $filters['sold_at_from']))
            ->when(isset($filters['sold_at_to']), fn (Builder $query) => $query->where('sold_at', '<=', $filters['sold_at_to']));
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class)->orderByRaw('sort_order IS NULL')->orderBy('sort_order')->orderBy('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    protected function casts(): array
    {
        return ['sold_at' => 'datetime', 'status' => SaleStatus::class, 'confirmed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
