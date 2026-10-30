<?php

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class MobileAuthController extends Controller
{
    public function login(Request $request, AuditLogService $audit): JsonResponse
    {
        $data = $request->validate([
            'login_id' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);
        $user = User::query()->where('login_id', $data['login_id'])->first();
        if (! $user || $user->status !== UserStatus::Active || ! Hash::check($data['password'], $user->password_hash)) {
            throw new AuthenticationException('ログインIDまたはパスワードが正しくありません。');
        }
        $expiresAt = now()->addDays(30);
        $token = $user->createToken($data['device_name'], ['mobile'], $expiresAt);
        $user->update(['last_login_at' => now()]);
        $audit->record(AuditAction::Login, 'USER', $user->id, [], ['device_name' => $data['device_name'], 'expires_at' => $expiresAt->toISOString()], [], $user);

        return response()->json(['data' => ['token' => $token->plainTextToken, 'token_type' => 'Bearer', 'expires_at' => $expiresAt->toISOString(), 'user' => $this->user($user)]]);
    }

    public function me(Request $request): array
    {
        return ['data' => ['user' => $this->user($request->user())]];
    }

    public function logout(Request $request, AuditLogService $audit): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token && method_exists($token, 'delete'), 401);
        $audit->record(AuditAction::Logout, 'USER', $request->user()->id, [], [], ['token_id' => $token->id], $request->user());
        $token->delete();

        return response()->json(null, 204);
    }

    private function user($user): array
    {
        return ['id' => (string) $user->id, 'login_id' => $user->login_id, 'display_name' => $user->display_name, 'roles' => $user->roles()->pluck('code')->values()];
    }
}
