<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'occurred_at' => $this->occurred_at?->toISOString(),
            'actor' => ['user_id' => $this->user_id, 'login_id' => $this->actor_login_id, 'display_name' => $this->actor_display_name],
            'action' => $this->action->value, 'auditable_type' => $this->auditable_type, 'auditable_id' => $this->auditable_id,
            'before_values' => $this->before_values ?? [], 'after_values' => $this->after_values ?? [], 'metadata' => $this->metadata ?? [],
            'ip_address' => $this->ip_address, 'user_agent' => $this->user_agent,
        ];
    }
}
