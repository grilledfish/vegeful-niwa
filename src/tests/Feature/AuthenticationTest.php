<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_user_can_log_in_and_last_login_is_updated(): void
    {
        $user = User::factory()->create(['password_hash' => 'correct-password']);

        $response = $this->postJson('/api/login', [
            'login_id' => $user->login_id,
            'password' => 'correct-password',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.login_id', $user->login_id)
            ->assertJsonMissingPath('data.password_hash');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(Hash::check('correct-password', $user->password_hash));
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password_hash' => 'correct-password']);

        $this->postJson('/api/login', ['login_id' => $user->login_id, 'password' => 'wrong-password'])
            ->assertUnauthorized();

        $this->assertGuest();
    }

    public function test_locked_user_is_rejected(): void
    {
        $user = User::factory()->locked()->create(['password_hash' => 'password']);

        $this->postJson('/api/login', ['login_id' => $user->login_id, 'password' => 'password'])
            ->assertStatus(423)
            ->assertJsonPath('message', 'このアカウントはロックされています。管理者へお問い合わせください。');
    }

    public function test_inactive_user_is_rejected(): void
    {
        $user = User::factory()->inactive()->create(['password_hash' => 'password']);

        $this->postJson('/api/login', ['login_id' => $user->login_id, 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('message', 'このアカウントは無効です。管理者へお問い合わせください。');
    }

    public function test_unauthenticated_user_cannot_get_me(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_authenticated_user_can_get_me_without_sensitive_fields(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.display_name', $user->display_name)
            ->assertJsonMissingPath('data.password_hash');
    }

    public function test_authenticated_user_can_log_out(): void
    {
        $user = User::factory()->create(['password_hash' => 'password']);

        $this->postJson('/api/login', ['login_id' => $user->login_id, 'password' => 'password'])->assertOk();
        $this->postJson('/api/logout')->assertOk();

        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_login_validation_is_applied(): void
    {
        $this->postJson('/api/login', [])->assertUnprocessable()->assertJsonValidationErrors(['login_id', 'password']);
    }

    public function test_database_rejects_an_unknown_user_status(): void
    {
        $this->expectException(QueryException::class);
        DB::table('users')->insert([
            'login_id' => 'invalid-status-user',
            'display_name' => 'Invalid Status',
            'password_hash' => Hash::make('password'),
            'status' => 'UNKNOWN',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
