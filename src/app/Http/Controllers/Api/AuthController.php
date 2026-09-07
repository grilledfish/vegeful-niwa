<?php

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(LoginRequest $request): UserResource|JsonResponse
    {
        $user = User::query()->where('login_id', $request->string('login_id'))->first();

        if (! $user || ! Hash::check($request->string('password'), $user->password_hash)) {
            return response()->json(['message' => 'ログインIDまたはパスワードが正しくありません。'], 401);
        }

        if ($user->status === UserStatus::Locked) {
            return response()->json(['message' => 'このアカウントはロックされています。管理者へお問い合わせください。'], 423);
        }

        if ($user->status === UserStatus::Inactive) {
            return response()->json(['message' => 'このアカウントは無効です。管理者へお問い合わせください。'], 403);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        app(AuditLogService::class)->record(AuditAction::Login, 'USER', $user->id, [], ['login_id' => $user->login_id], [], $user);

        return new UserResource($user->load('roles'));
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            app(AuditLogService::class)->record(AuditAction::Logout, 'USER', $user->id, [], ['login_id' => $user->login_id], [], $user);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Auth::forgetGuards();

        return response()->json(['message' => 'ログアウトしました。']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('roles'));
    }
}
