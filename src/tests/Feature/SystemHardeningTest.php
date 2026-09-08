<?php

namespace Tests\Feature;

use App\Enums\IdempotencyOperation;
use App\Enums\IdempotencyStatus;
use App\Models\IdempotencyKey;
use App\Models\Ingredient;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function user(string $role = 'ADMIN'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    public function test_idempotency_cleanup_removes_only_old_completed_records(): void
    {
        $user = $this->user();
        $old = CarbonImmutable::now()->subDays(31);
        $recent = CarbonImmutable::now()->subDays(2);

        foreach ([
            ['old-completed', IdempotencyStatus::Completed, $old, $old],
            ['recent-completed', IdempotencyStatus::Completed, $recent, $recent],
            ['old-processing', IdempotencyStatus::Processing, $old, null],
            ['old-failed', IdempotencyStatus::Failed, $old, null],
        ] as [$key, $status, $createdAt, $completedAt]) {
            IdempotencyKey::query()->create([
                'user_id' => $user->id,
                'idempotency_key' => $key,
                'operation' => IdempotencyOperation::PurchaseConfirm,
                'request_hash' => hash('sha256', $key),
                'status' => $status,
                'response_status' => $status === IdempotencyStatus::Completed ? 200 : null,
                'response_body' => $status === IdempotencyStatus::Completed ? ['data' => []] : null,
                'created_at' => $createdAt,
                'completed_at' => $completedAt,
                'expires_at' => $createdAt->addDay(),
            ]);
        }

        $this->artisan('idempotency:cleanup')->assertExitCode(0);
        $this->assertDatabaseMissing('idempotency_keys', ['idempotency_key' => 'old-completed']);
        $this->assertDatabaseHas('idempotency_keys', ['idempotency_key' => 'recent-completed']);
        $this->assertDatabaseHas('idempotency_keys', ['idempotency_key' => 'old-processing']);
        $this->assertDatabaseHas('idempotency_keys', ['idempotency_key' => 'old-failed']);
    }

    public function test_users_cannot_reach_strong_operations_or_audit_logs(): void
    {
        $user = $this->user('USER');
        $ingredient = Ingredient::factory()->create();

        $this->actingAs($user)->getJson('/api/audit-logs')->assertForbidden();
        $this->actingAs($user)->getJson('/api/dashboard/daily-operations?business_date=2026-09-08')->assertForbidden();
        $this->actingAs($user)->postJson("/api/ingredients/{$ingredient->id}/adjust-moving-average-cost", ['new_cost' => '1.0000', 'reason' => '不正'])->assertForbidden();
    }
}
