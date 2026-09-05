<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReorderSuggestionTest extends TestCase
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

    private function movement(Ingredient $ingredient, User $user, string $quantity, string $date = '2026-09-05'): StockMovement
    {
        return StockMovement::query()->create([
            'ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::Adjustment, 'quantity' => $quantity,
            'unit_cost' => $ingredient->moving_avg_cost, 'reference_type' => 'REORDER_TEST', 'reference_id' => random_int(1, 999999999),
            'occurred_at' => CarbonImmutable::parse($date.' 12:00:00', 'Asia/Tokyo')->utc(), 'business_date' => $date,
            'reason' => 'reorder test', 'created_by' => $user->id,
        ]);
    }

    private function saleMovement(Ingredient $ingredient, User $user, string $quantity, string $date = '2026-09-05'): StockMovement
    {
        return $this->movement($ingredient, $user, $quantity, $date)->forceFill(['movement_type' => StockMovementType::Sale])->save() ? StockMovement::query()->latest('id')->firstOrFail() : throw new \RuntimeException('movement failed');
    }

    private function purchaseItem(Ingredient $ingredient, Supplier $supplier, PurchaseStatus $status, string $ordered, string $received, string $unitPrice = '100.0000'): PurchaseItem
    {
        $purchase = Purchase::factory()->create(['supplier_id' => $supplier->id, 'status' => $status]);

        return PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => $ordered, 'received_quantity' => $received, 'unit_price' => $unitPrice, 'amount' => '100.00']);
    }

    public function test_open_purchase_quantity_and_partial_receipt_are_reflected(): void
    {
        $user = $this->user('BUYER');
        $ingredient = Ingredient::factory()->create(['safety_stock' => '3.000', 'moving_avg_cost' => '100.0000']);
        $supplier = Supplier::factory()->create();
        $item = $this->purchaseItem($ingredient, $supplier, PurchaseStatus::Partial, '10.000', '4.000', '120.0000');
        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->assertOk()->json('data'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertSame('6.000', $row['open_purchase_quantity']);
        $item->update(['received_quantity' => '10.000']);
        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertSame('0.000', $row['open_purchase_quantity']);
    }

    public function test_cancelled_and_received_purchases_are_excluded_from_open_quantity(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create();
        $supplier = Supplier::factory()->create();
        $this->purchaseItem($ingredient, $supplier, PurchaseStatus::Cancelled, '20.000', '0.000');
        $this->purchaseItem($ingredient, $supplier, PurchaseStatus::Received, '20.000', '20.000');
        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertSame('0.000', $row['open_purchase_quantity']);
    }

    public function test_recommended_quantity_uses_current_stock_open_stock_usage_and_safety_stock(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['safety_stock' => '3.000', 'moving_avg_cost' => '100.0000']);
        $supplier = Supplier::factory()->create(['name' => '青森仕入先']);
        $this->movement($ingredient, $user, '35.000');
        $this->saleMovement($ingredient, $user, '-30.000', '2026-08-20');
        $this->purchaseItem($ingredient, $supplier, PurchaseStatus::Ordered, '2.000', '0.000', '120.0000');
        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertSame('30.000', $row['usage_30_days']);
        $this->assertSame('1.000', $row['average_daily_usage']);
        $this->assertSame('10.000', $row['target_stock']);
        $this->assertSame('7.000', $row['available_stock']);
        $this->assertSame('3.000', $row['recommended_order_quantity']);
        $this->assertTrue($row['needs_order']);
        $this->assertSame('青森仕入先', $row['supplier']['name']);
    }

    public function test_usage_is_sale_only_and_target_shortage_is_calculated(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['safety_stock' => '3.000', 'moving_avg_cost' => '100.0000']);
        $this->movement($ingredient, $user, '45.000');
        $this->saleMovement($ingredient, $user, '-30.000');
        $waste = $this->movement($ingredient, $user, '-10.000');
        $waste->update(['movement_type' => StockMovementType::Waste]);
        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertSame('30.000', $row['usage_30_days']);
        $this->assertSame('1.000', $row['average_daily_usage']);
        $this->assertSame('10.000', $row['target_stock']);
        $this->assertSame('5.000', $row['shortage_quantity']);
        $this->assertSame('5.000', $row['recommended_order_quantity']);
        $this->assertSame('500.00', $row['estimated_order_amount']);
    }

    public function test_priorities_cover_critical_high_medium_and_none(): void
    {
        $user = $this->user();
        $cases = [
            ['negative', '-1.000', '5.000', 'CRITICAL'],
            ['zero', '0.000', '5.000', 'CRITICAL'],
            ['high', '2.000', '5.000', 'HIGH'],
            ['medium', '5.000', '5.000', 'MEDIUM'],
            ['none', '10.000', '5.000', 'NONE'],
        ];
        foreach ($cases as [$name, $stock, $safety, $priority]) {
            $ingredient = Ingredient::factory()->create(['name' => $name, 'safety_stock' => $safety]);
            if ($stock !== '0.000' && $name !== 'medium') {
                $this->movement($ingredient, $user, $stock);
            }
            if ($name === 'medium') {
                $this->movement($ingredient, $user, '35.000');
                $this->saleMovement($ingredient, $user, '-30.000');
            }
        }
        $rows = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->keyBy('ingredient_name');
        foreach ($cases as [$name, , , $priority]) {
            $this->assertSame($priority, $rows[$name]['priority']);
        }
    }

    public function test_supplier_missing_is_visible_and_unit_cost_falls_back_to_moving_average(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['name' => '仕入先なし', 'moving_avg_cost' => '80.0000', 'safety_stock' => '10.000']);
        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertNull($row['supplier']);
        $this->assertSame('80.0000', $row['estimated_unit_cost']);
    }

    public function test_summary_and_filters_work_without_creating_purchases_or_movements(): void
    {
        $user = $this->user('BUYER');
        $ingredient = Ingredient::factory()->create(['name' => '検索対象', 'safety_stock' => '10.000']);
        $beforePurchases = Purchase::query()->count();
        $beforeMovements = StockMovement::query()->count();
        $this->actingAs($user)->getJson('/api/reorder-suggestions/summary')->assertOk()
            ->assertJsonPath('data.ingredient_count', 1)->assertJsonPath('data.needs_order_count', 1)->assertJsonPath('data.critical_count', 1);
        $this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients?needs_order=0')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients?priority=CRITICAL&search=検索対象')->assertOk()->assertJsonPath('data.0.ingredient_id', $ingredient->id);
        $this->assertSame($beforePurchases, Purchase::query()->count());
        $this->assertSame($beforeMovements, StockMovement::query()->count());
    }

    public function test_reorder_suggestion_policy_and_validation(): void
    {
        $this->actingAs($this->user('USER'))->getJson('/api/reorder-suggestions/summary')->assertForbidden();
        $user = $this->user('BUYER');
        $this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients?limit=101')->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients?priority=BAD')->assertUnprocessable()->assertJsonValidationErrors('priority');
        $this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients?supplier_id=999999')->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
    }
}
