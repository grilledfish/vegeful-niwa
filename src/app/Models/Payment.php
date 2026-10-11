<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_order_id', 'provider', 'provider_payment_id', 'status', 'currency', 'amount', 'captured_at'])]
class Payment extends Model
{
    public function customerOrder(): BelongsTo
    {
        return $this->belongsTo(CustomerOrder::class);
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'captured_at' => 'datetime'];
    }
}
