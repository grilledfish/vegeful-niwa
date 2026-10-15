<?php

namespace App\Models;

use App\Enums\PointTransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'type', 'points', 'reference_type', 'reference_id', 'description', 'rule_code', 'rule_version', 'operation_id', 'ledger_role', 'metadata', 'reversal_of_point_transaction_id'])] class PointTransaction extends Model
{
    protected function casts(): array
    {
        return ['type' => PointTransactionType::class, 'metadata' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_point_transaction_id');
    }
}
