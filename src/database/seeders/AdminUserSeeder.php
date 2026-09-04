<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $loginId = env('SEED_ADMIN_LOGIN_ID');
        $password = env('SEED_ADMIN_PASSWORD');

        if (! is_string($loginId) || $loginId === '' || ! is_string($password) || $password === '') {
            $this->command?->warn('SEED_ADMIN_LOGIN_ID / SEED_ADMIN_PASSWORD が未設定のため、開発用ADMINユーザーは作成しません。');

            return;
        }

        $user = User::query()->updateOrCreate(
            ['login_id' => $loginId],
            [
                'display_name' => env('SEED_ADMIN_DISPLAY_NAME', '開発管理者'),
                'email' => env('SEED_ADMIN_EMAIL') ?: null,
                'password_hash' => $password,
                'status' => UserStatus::Active,
            ],
        );

        $user->roles()->syncWithoutDetaching(Role::query()->where('code', 'ADMIN')->firstOrFail());
    }
}
