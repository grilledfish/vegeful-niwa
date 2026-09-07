<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditLogService
{
    /** @param array<string, mixed> $before @param array<string, mixed> $after @param array<string, mixed> $metadata */
    public function record(AuditAction|string $action, string $auditableType, ?int $auditableId, array $before = [], array $after = [], array $metadata = [], ?User $user = null): AuditLog
    {
        $actor = $user ?? Auth::user();
        $request = request();

        return AuditLog::query()->create([
            'occurred_at' => now(),
            'user_id' => $actor?->id,
            'actor_login_id' => $actor?->login_id,
            'actor_display_name' => $actor?->display_name,
            'action' => $action instanceof AuditAction ? $action : AuditAction::from($action),
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'before_values' => $before ?: null,
            'after_values' => $after ?: null,
            'metadata' => $metadata ?: null,
            'ip_address' => $request instanceof Request ? $request->ip() : null,
            'user_agent' => $request instanceof Request ? mb_substr((string) $request->userAgent(), 0, 1000) : null,
            'created_at' => now(),
        ]);
    }
}
