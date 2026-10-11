<?php

namespace App\Models;

use App\Enums\CustomerOrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['order_no', 'user_id', 'store_id', 'pickup_slot_id', 'sale_id', 'status', 'pickup_at', 'payment_expires_at', 'subtotal', 'tax_amount', 'total_amount', 'version', 'accepted_at', 'preparing_at', 'ready_at', 'completed_at', 'cancelled_at', 'cancelled_by', 'cancellation_reason'])]
class CustomerOrder extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function pickupSlot(): BelongsTo
    {
        return $this->belongsTo(PickupSlot::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerOrderItem::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    protected function casts(): array
    {
        return ['status' => CustomerOrderStatus::class, 'pickup_at' => 'datetime', 'payment_expires_at' => 'datetime', 'subtotal' => 'decimal:2', 'tax_amount' => 'decimal:2', 'total_amount' => 'decimal:2', 'version' => 'integer', 'accepted_at' => 'datetime', 'preparing_at' => 'datetime', 'ready_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
