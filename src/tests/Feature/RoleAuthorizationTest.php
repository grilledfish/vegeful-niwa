<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_roles_seeder_registers_all_six_roles(): void
    {
        $this->seed(RolesSeeder::class);

        $this->assertSame(
            ['ADMIN', 'BUYER', 'INPUT', 'OWNER', 'REVIEWER', 'USER'],
            Role::query()->orderBy('code')->pluck('code')->all(),
        );
    }

    public function test_duplicate_user_role_is_prevented_by_database(): void
    {
        $this->seed(RolesSeeder::class);
        $user = User::factory()->create();
        $role = Role::query()->where('code', 'ADMIN')->firstOrFail();
        $user->roles()->attach($role);

        $this->expectException(QueryException::class);
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => $role->id]);
    }

    public function test_has_role_and_has_any_role_use_role_codes(): void
    {
        $this->seed(RolesSeeder::class);
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', 'BUYER')->firstOrFail());

        $this->assertTrue($user->hasRole('buyer'));
        $this->assertTrue($user->hasAnyRole(['OWNER', 'BUYER']));
        $this->assertFalse($user->hasRole('ADMIN'));
        $this->assertFalse($user->hasAnyRole(['INPUT', 'REVIEWER']));
    }

    public function test_role_gates_authorize_only_assigned_roles(): void
    {
        $this->seed(RolesSeeder::class);
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', 'REVIEWER')->firstOrFail());

        $this->assertTrue(Gate::forUser($user)->allows('role.REVIEWER'));
        $this->assertFalse(Gate::forUser($user)->allows('role.ADMIN'));
    }
}
