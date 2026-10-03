<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket039MobileOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_management_can_view_mobile_console_and_customer_cannot(): void
    {
        $response = $this->actingAs($this->user('OWNER'))->getJson('/api/mobile-operations')->assertOk();
        $response->assertJsonPath('data.kpis.orders_waiting', 0)->assertJsonCount(4, 'data.queues')->assertJsonCount(9, 'data.orders');
        $this->actingAs($this->user('REVIEWER'))->getJson('/api/mobile-operations')->assertOk();
        $this->actingAs($this->user('USER'))->getJson('/api/mobile-operations')->assertForbidden();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }
}
