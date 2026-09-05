<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\Role;
use App\Models\SaleItemCost;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $now = CarbonImmutable::parse('2026-09-05 12:00:00', 'Asia/Tokyo');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'ADMIN'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function movement(Ingredient $ingredient, User $user, StockMovementType $type, string $quantity, string $date): StockMovement
    {
        return StockMovement::query()->create([
            'ingredient_id' => $ingredient->id,
            'movement_type' => $type,
            'quantity' => $quantity,
            'unit_cost' => $ingredient->moving_avg_cost,
            'reference_type' => 'INVENTORY_DASHBOARD_TEST',
            'reference_id' => random_int(1, 999999999),
            'occurred_at' => CarbonImmutable::parse($date.' 12:00:00', 'Asia/Tokyo')->utc(),
            'business_date' => $date,
            'reason' => 'dashboard test',
            'created_by' => $user->id,
        ]);
    }

    public function test_inventory_aggregates_every_movement_and_includes_ingredients_without_movements(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['name' => 'バナナ', 'safety_stock' => '8.000']);
        $empty = Ingredient::factory()->create(['name' => 'りんご', 'safety_stock' => '0.000']);
        $this->movement($ingredient, $user, StockMovementType::Purchase, '10.000', '2026-09-01');
        $this->movement($ingredient, $user, StockMovementType::Sale, '-2.000', '2026-09-02');
        $this->movement($ingredient, $user, StockMovementType::Waste, '-1.000', '2026-09-03');
        $this->movement($ingredient, $user, StockMovementType::Adjustment, '0.500', '2026-09-04');

        $response = $this->actingAs($user)->getJson('/api/inventory-dashboard/ingredients')->assertOk()->assertJsonCount(2, 'data');
        $rows = collect($response->json('data'))->keyBy('ingredient_id');
        $this->assertSame('7.500', $rows[$ingredient->id]['current_stock']);
        $this->assertSame('LOW_STOCK', $rows[$ingredient->id]['stock_status']);
        $this->assertSame('2.000', $rows[$ingredient->id]['usage_7_days']);
        $this->assertSame('2.000', $rows[$ingredient->id]['usage_30_days']);
        $this->assertSame('1.000', $rows[$ingredient->id]['waste_30_days']);
        $this->assertSame('0.000', $rows[$empty->id]['current_stock']);
        $this->assertSame('OUT_OF_STOCK', $rows[$empty->id]['stock_status']);
    }

    public function test_usage_periods_only_include_sale_movements_in_their_business_date_windows(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create();
        $this->movement($ingredient, $user, StockMovementType::Sale, '-1.250', '2026-09-05');
        $this->movement($ingredient, $user, StockMovementType::Sale, '-2.000', '2026-08-28');
        $this->movement($ingredient, $user, StockMovementType::Sale, '-4.000', '2026-07-01');
        $this->movement($ingredient, $user, StockMovementType::Waste, '-8.000', '2026-09-05');

        $response = $this->actingAs($user)->getJson('/api/inventory-dashboard/ingredients')->assertOk();
        $response
            ->assertJsonPath('data.0.usage_7_days', '1.250')
            ->assertJsonPath('data.0.usage_30_days', '3.250')
            ->assertJsonPath('data.0.waste_30_days', '8.000');
    }

    public function test_all_stock_status_boundaries_are_classified_without_clamping_negative_stock(): void
    {
        $user = $this->user();
        $negative = Ingredient::factory()->create(['safety_stock' => '1.000']);
        $zero = Ingredient::factory()->create(['safety_stock' => '0.000']);
        $equal = Ingredient::factory()->create(['safety_stock' => '5.000']);
        $positiveWithZeroSafety = Ingredient::factory()->create(['safety_stock' => '0.000']);
        $this->movement($negative, $user, StockMovementType::Sale, '-1.000', '2026-09-05');
        $this->movement($equal, $user, StockMovementType::Purchase, '5.000', '2026-09-05');
        $this->movement($positiveWithZeroSafety, $user, StockMovementType::Purchase, '1.000', '2026-09-05');

        $rows = collect($this->actingAs($user)->getJson('/api/inventory-dashboard/ingredients')->assertOk()->json('data'))->keyBy('ingredient_id');
        $this->assertSame('-1.000', $rows[$negative->id]['current_stock']);
        $this->assertSame('NEGATIVE', $rows[$negative->id]['stock_status']);
        $this->assertSame('OUT_OF_STOCK', $rows[$zero->id]['stock_status']);
        $this->assertSame('OK', $rows[$equal->id]['stock_status']);
        $this->assertSame('OK', $rows[$positiveWithZeroSafety->id]['stock_status']);
    }

    public function test_inventory_value_uses_current_moving_average_cost_without_changing_sale_snapshot(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '100.0000', 'safety_stock' => '0.000']);
        $this->movement($ingredient, $user, StockMovementType::Purchase, '3.333', '2026-09-05');
        $snapshot = SaleItemCost::factory()->create(['ingredient_id' => $ingredient->id, 'unit_cost' => '80.0000', 'cost' => '80.00']);

        $this->actingAs($user)->getJson('/api/inventory-dashboard/ingredients')->assertJsonPath('data.0.inventory_value', '333.30');
        $ingredient->update(['moving_avg_cost' => '120.0000']);
        $this->actingAs($user)->getJson('/api/inventory-dashboard/ingredients')->assertJsonPath('data.0.inventory_value', '399.96');
        $this->assertSame('80.0000', $snapshot->refresh()->unit_cost);
        $this->assertSame('80.00', $snapshot->cost);
    }

    public function test_summary_counts_statuses_and_signed_inventory_values(): void
    {
        $user = $this->user();
        foreach ([['-1.000', '5.000'], ['0.000', '5.000'], ['2.000', '5.000'], ['5.000', '5.000']] as [$stock, $safety]) {
            $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '10.0000', 'safety_stock' => $safety]);
            if ($stock !== '0.000') {
                $this->movement($ingredient, $user, StockMovementType::Adjustment, $stock, '2026-09-05');
            }
        }

        $this->actingAs($user)->getJson('/api/inventory-dashboard/summary')->assertOk()
            ->assertJsonPath('data.ingredient_count', 4)
            ->assertJsonPath('data.negative_count', 1)
            ->assertJsonPath('data.out_of_stock_count', 1)
            ->assertJsonPath('data.low_stock_count', 1)
            ->assertJsonPath('data.ok_count', 1)
            ->assertJsonPath('data.total_inventory_value', '60.00')
            ->assertJsonPath('data.negative_inventory_value', '-10.00');
    }

    public function test_low_stock_endpoint_excludes_ok_and_filters_search_without_raw_sql(): void
    {
        $user = $this->user();
        Ingredient::factory()->create(['name' => '安全なバナナ', 'safety_stock' => '0.000']);
        Ingredient::factory()->create(['name' => '不足りんご', 'safety_stock' => '5.000']);

        $this->actingAs($user)->getJson('/api/inventory-dashboard/low-stock?search=りんご')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ingredient_name', '不足りんご')
            ->assertJsonPath('data.0.stock_status', 'OUT_OF_STOCK');
        $this->actingAs($user)->getJson('/api/inventory-dashboard/ingredients?status=INVALID')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->actingAs($user)->getJson('/api/inventory-dashboard/ingredients?limit=101')->assertUnprocessable()->assertJsonValidationErrors('limit');
    }

    public function test_safety_stock_is_saved_and_negative_value_is_rejected(): void
    {
        $user = $this->user();
        $payload = ['ingredient_code' => 'ING-SAFE', 'name' => '安全在庫材料', 'base_unit' => 'kg', 'standard_cost' => '10.0000', 'moving_avg_cost' => '10.0000', 'minimum_stock' => '0.000', 'safety_stock' => '4.500', 'active' => true];
        $this->actingAs($user)->postJson('/api/ingredients', $payload)->assertCreated()->assertJsonPath('data.safety_stock', '4.500');
        $this->actingAs($user)->postJson('/api/ingredients', [...$payload, 'ingredient_code' => 'ING-NEG', 'safety_stock' => '-0.001'])
            ->assertUnprocessable()->assertJsonValidationErrors('safety_stock');
    }

    public function test_authorized_inventory_roles_can_view_dashboard_but_user_cannot(): void
    {
        foreach (['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER'] as $role) {
            $this->actingAs($this->user($role))->getJson('/api/inventory-dashboard/summary')->assertOk();
        }
        $this->actingAs($this->user('USER'))->getJson('/api/inventory-dashboard/summary')->assertForbidden();
    }
}
