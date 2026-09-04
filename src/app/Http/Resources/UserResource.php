<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'login_id' => $this->login_id,
            'display_name' => $this->display_name,
            'email' => $this->email,
            'status' => $this->status->value,
            'last_login_at' => $this->last_login_at,
            'roles' => $this->roles->pluck('code')->values(),
        ];
    }
}
