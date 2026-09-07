<?php

namespace App\Models;

use App\Enums\IdempotencyOperation;
use App\Enums\IdempotencyStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'idempotency_key', 'operation', 'request_hash', 'status', 'response_status', 'response_body', 'resource_type', 'resource_id', 'created_at', 'completed_at', 'expires_at'])]
class IdempotencyKey extends Model
{
    public $timestamps = false;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'operation' => IdempotencyOperation::class,
            'status' => IdempotencyStatus::class,
            'response_body' => 'array',
            'response_status' => 'integer',
            'created_at' => 'datetime',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
