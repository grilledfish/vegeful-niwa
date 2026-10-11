<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierIngredientOrderSetting;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Ticket031OrderSettingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function user(string $role = 'BUYER'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => Supplier::factory()->create()->id,
            'ingredient_id' => Ingredient::factory()->create()->id,
            'order_unit_type' => 'CASE',
            'units_per_case' => '12.000',
            'minimum_order_quantity' => '1.000',
            'order_quantity_increment' => '1.000',
        ], $overrides);
    }

    public function test_buyer_can_create_case_setting_with_default_coverage_days(): void
    {
        $response = $this->actingAs($this->user())->postJson('/api/order-settings', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('data.order_unit_type', 'CASE')
            ->assertJsonPath('data.units_per_case', '12.000')
            ->assertJsonPath('data.default_coverage_days', '1.500');
        $this->assertDatabaseHas('supplier_ingredient_order_settings', ['default_coverage_days' => 1.5]);
        $this->assertTrue(AuditLog::query()->where('auditable_type', 'SUPPLIER_INGREDIENT_ORDER_SETTING')->exists());
    }

    public function test_each_setting_clears_units_per_case(): void
    {
        $response = $this->actingAs($this->user())->postJson('/api/order-settings', $this->payload([
            'order_unit_type' => 'EACH',
            'units_per_case' => '99.000',
        ]));

        $response->assertCreated()->assertJsonPath('data.units_per_case', null);
    }

    public function test_case_setting_requires_units_per_case(): void
    {
        $payload = $this->payload();
        unset($payload['units_per_case']);

        $this->actingAs($this->user())->postJson('/api/order-settings', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('units_per_case');
    }

    public function test_supplier_and_ingredient_pair_must_be_unique(): void
    {
        $payload = $this->payload();
        $this->actingAs($this->user())->postJson('/api/order-settings', $payload)->assertCreated();
        $this->actingAs($this->user())->postJson('/api/order-settings', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('ingredient_id');
    }

    public function test_non_positive_quantities_are_rejected(): void
    {
        $this->actingAs($this->user())->postJson('/api/order-settings', $this->payload([
            'minimum_order_quantity' => '0.000',
            'order_quantity_increment' => '-1.000',
            'default_coverage_days' => '0.000',
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'minimum_order_quantity', 'order_quantity_increment', 'default_coverage_days',
        ]);
    }

    public function test_user_role_cannot_manage_order_settings(): void
    {
        $this->actingAs($this->user('USER'))->postJson('/api/order-settings', $this->payload())->assertForbidden();
    }

    public function test_reviewer_can_view_but_cannot_update(): void
    {
        $setting = SupplierIngredientOrderSetting::query()->create($this->payload());
        $user = $this->user('REVIEWER');

        $this->actingAs($user)->getJson('/api/order-settings')->assertOk();
        $this->actingAs($user)->patchJson("/api/order-settings/{$setting->id}", ['default_coverage_days' => '2.000'])->assertForbidden();
    }

    public function test_database_constraints_reject_invalid_case_setting(): void
    {
        $this->expectException(\Throwable::class);
        $payload = $this->payload(['units_per_case' => null]);
        DB::table('supplier_ingredient_order_settings')->insert([...$payload, 'default_coverage_days' => '1.500', 'active' => true]);
    }
}
