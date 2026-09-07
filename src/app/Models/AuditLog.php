<?php

namespace App\Models;

use App\Enums\AuditAction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['occurred_at', 'user_id', 'actor_login_id', 'actor_display_name', 'action', 'auditable_type', 'auditable_id', 'before_values', 'after_values', 'metadata', 'ip_address', 'user_agent', 'created_at'])]
class AuditLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'action' => AuditAction::class,
            'before_values' => 'array',
            'after_values' => 'array',
            'metadata' => 'array',
        ];
    }
}
