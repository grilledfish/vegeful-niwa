<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListAuditLogRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    public function index(ListAuditLogRequest $request)
    {
        Gate::authorize('viewAny', AuditLog::class);
        $input = $request->validated();
        $query = AuditLog::query()
            ->when(isset($input['from']), fn ($q) => $q->whereDate('occurred_at', '>=', $input['from']))
            ->when(isset($input['to']), fn ($q) => $q->whereDate('occurred_at', '<=', $input['to']))
            ->when(isset($input['user_id']), fn ($q) => $q->where('user_id', $input['user_id']))
            ->when(isset($input['action']), fn ($q) => $q->where('action', $input['action']))
            ->when(isset($input['auditable_type']), fn ($q) => $q->where('auditable_type', $input['auditable_type']))
            ->when(isset($input['auditable_id']), fn ($q) => $q->where('auditable_id', $input['auditable_id']))
            ->when(isset($input['actor_login_id']), fn ($q) => $q->whereLike('actor_login_id', '%'.$input['actor_login_id'].'%'))
            ->orderByDesc('occurred_at')->orderByDesc('id');

        return AuditLogResource::collection($query->paginate($input['per_page'] ?? 20)->withQueryString());
    }

    public function show(AuditLog $auditLog): AuditLogResource
    {
        Gate::authorize('view', $auditLog);

        return new AuditLogResource($auditLog);
    }
}
