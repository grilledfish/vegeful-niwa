<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierMasterTest extends TestCase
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
        $user->roles()->attach(Role::where('code', $role)->firstOrFail());

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge(['supplier_code' => 'SUP-001', 'name' => 'テスト青果', 'contact_name' => '担当者', 'telephone' => '000-0000-0000', 'email' => 'test@example.com', 'active' => true], $overrides);
    }

    public function test_list_returns_active_suppliers(): void
    {
        Supplier::factory()->create(['supplier_code' => 'S-A']);
        Supplier::factory()->create(['active' => false]);
        $this->actingAs($this->user())->getJson('/api/suppliers')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.supplier_code', 'S-A');
    }

    public function test_detail_is_returned(): void
    {
        $item = Supplier::factory()->create();
        $this->actingAs($this->user())->getJson("/api/suppliers/{$item->id}")->assertOk()->assertJsonPath('data.id', $item->id);
    }

    public function test_supplier_can_be_created(): void
    {
        $this->actingAs($this->user())->postJson('/api/suppliers', $this->payload())->assertCreated()->assertJsonPath('data.contact_name', '担当者');
    }

    public function test_supplier_can_be_updated_without_false_duplicate(): void
    {
        $item = Supplier::factory()->create(['supplier_code' => 'SUP-001']);
        $this->actingAs($this->user())->putJson("/api/suppliers/{$item->id}", $this->payload(['name' => '更新仕入先']))->assertOk()->assertJsonPath('data.name', '更新仕入先');
    }

    public function test_duplicate_code_is_rejected(): void
    {
        Supplier::factory()->create(['supplier_code' => 'SUP-001']);
        $this->actingAs($this->user())->postJson('/api/suppliers', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('supplier_code');
    }

    public function test_supplier_can_be_deactivated(): void
    {
        $item = Supplier::factory()->create();
        $this->actingAs($this->user())->patchJson("/api/suppliers/{$item->id}", ['active' => false])->assertOk();
        $this->assertFalse($item->fresh()->active);
    }

    public function test_unauthenticated_access_is_rejected(): void
    {
        $this->getJson('/api/suppliers')->assertUnauthorized();
    }

    public function test_user_role_is_forbidden(): void
    {
        $this->actingAs($this->user('USER'))->getJson('/api/suppliers')->assertForbidden();
    }

    public function test_buyer_can_manage_suppliers(): void
    {
        $this->actingAs($this->user('BUYER'))->postJson('/api/suppliers', $this->payload())->assertCreated();
    }

    public function test_unexpected_fields_are_not_persisted(): void
    {
        $response = $this->actingAs($this->user())->postJson('/api/suppliers', $this->payload(['address' => '追加禁止項目']));
        $response->assertCreated()->assertJsonMissingPath('data.address');
        $this->assertArrayNotHasKey('address', Supplier::firstOrFail()->getAttributes());
    }
}
