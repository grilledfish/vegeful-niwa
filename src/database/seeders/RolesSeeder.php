<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            'ADMIN' => '管理者',
            'OWNER' => '経営者',
            'BUYER' => '仕入担当',
            'INPUT' => '入力担当',
            'REVIEWER' => '確認担当',
            'USER' => '一般利用者',
        ];

        foreach ($roles as $code => $name) {
            Role::query()->updateOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
