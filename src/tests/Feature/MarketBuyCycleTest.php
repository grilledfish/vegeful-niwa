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

class MarketBuyCycleTest extends TestCase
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

    private function user(string $role = 'BUYER'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function sale(Ingredient $ingredient, User $user, string $quantity, string $date): void
    {
        StockMovement::query()->create([
            'ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::Sale, 'quantity' => $quantity,
            'unit_cost' => $ingredient->moving_avg_cost, 'reference_type' => 'MARKET_BUY_TEST', 'reference_id' => random_int(1, 999999999),
            'occurred_at' => CarbonImmutable::parse($date.' 12:00:00', 'Asia/Tokyo')->utc(), 'business_date' => $date,
            'reason' => 'test sale', 'created_by' => $user->id,
        ]);
    }

    private function orderedPurchase(Ingredient $ingredient, string $quantity = '10.000'): array
    {
        $supplier = Supplier::factory()->create();
        $purchase = Purchase::factory()->create(['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Ordered]);
        $item = PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => $quantity, 'received_quantity' => '0.000', 'unit_price' => '100.0000', 'amount' => '1000.00']);

        return [$purchase, $item];
    }

    public function test_default_buy_cycle_is_one_and_does_not_use_seven_day_replenishment(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['safety_stock' => '2.000']);
        $this->sale($ingredient, $user, '-3.000', '2026-08-16');
        $this->sale($ingredient, $user, '-3.000', '2026-08-23');
        $this->sale($ingredient, $user, '-3.000', '2026-08-30');
        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);

        $this->assertSame(1, $row['buy_cycle_days']);
        $this->assertSame('3.000', $row['weekday_average_usage']);
        $this->assertSame(3, $row['weekday_sample_count']);
        $this->assertSame('3.000', $row['expected_daily_usage']);
        $this->assertSame('3.000', $row['expected_usage_until_next_buy']);
        $this->assertSame('5.000', $row['target_stock']);
        $this->assertSame('WEEKDAY', $row['expected_usage_basis']);
    }

    public function test_weekday_average_falls_back_to_thirty_day_average_when_samples_are_insufficient(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['safety_stock' => '2.000']);
        $this->sale($ingredient, $user, '-6.000', '2026-08-30');
        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);

        $this->assertNull($row['weekday_average_usage']);
        $this->assertSame(1, $row['weekday_sample_count']);
        $this->assertSame('0.200', $row['expected_daily_usage']);
        $this->assertSame('0.200', $row['expected_usage_until_next_buy']);
        $this->assertSame('30_DAY_AVERAGE', $row['expected_usage_basis']);
    }

    public function test_buy_cycle_two_days_scales_expected_usage_and_target(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['safety_stock' => '2.000']);
        $this->sale($ingredient, $user, '-3.000', '2026-08-10');
        $this->sale($ingredient, $user, '-3.000', '2026-08-17');
        $this->sale($ingredient, $user, '-3.000', '2026-08-24');
        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients?buy_cycle_days=2')->json('data'))->firstWhere('ingredient_id', $ingredient->id);

        $this->assertSame(2, $row['buy_cycle_days']);
        $this->assertSame('3.000', $row['expected_daily_usage']);
        $this->assertSame('6.000', $row['expected_usage_until_next_buy']);
        $this->assertSame('8.000', $row['target_stock']);
    }

    public function test_summary_uses_the_requested_buy_cycle_days(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['safety_stock' => '0.000']);
        $this->sale($ingredient, $user, '-3.000', '2026-08-10');
        $this->sale($ingredient, $user, '-3.000', '2026-08-17');
        $this->sale($ingredient, $user, '-3.000', '2026-08-24');

        StockMovement::query()->create([
            'ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::Purchase, 'quantity' => '13.000',
            'unit_cost' => '1.0000', 'reference_type' => 'MARKET_BUY_TEST', 'reference_id' => random_int(1, 999999999),
            'occurred_at' => now(), 'business_date' => '2026-09-05', 'reason' => 'test purchase', 'created_by' => $user->id,
        ]);

        $this->actingAs($user)->getJson('/api/reorder-suggestions/summary?buy_cycle_days=1')->assertOk()
            ->assertJsonPath('data.needs_order_count', 0);
        $this->actingAs($user)->getJson('/api/reorder-suggestions/summary?buy_cycle_days=2')->assertOk()
            ->assertJsonPath('data.needs_order_count', 1);
    }

    public function test_ordered_and_receipt_quantities_are_not_double_counted(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['safety_stock' => '0.000']);
        [$purchase, $item] = $this->orderedPurchase($ingredient);
        $before = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertSame('10.000', $before['open_purchase_quantity']);
        $this->assertSame('10.000', $before['available_stock']);

        $receiptId = $this->actingAs($user)->postJson('/api/receipts', [
            'purchase_id' => $purchase->id, 'received_at' => '2026-09-05T11:00:00+09:00', 'business_date' => '2026-09-05',
            'items' => [['purchase_item_id' => $item->id, 'quantity' => '4.000', 'unit_price' => '100.0000']],
        ])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/receipts/{$receiptId}/confirm")->assertOk();
        $partial = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertSame('4.000', $partial['current_stock']);
        $this->assertSame('6.000', $partial['open_purchase_quantity']);
        $this->assertSame('10.000', $partial['available_stock']);

        $secondId = $this->actingAs($user)->postJson('/api/receipts', [
            'purchase_id' => $purchase->fresh()->id, 'received_at' => '2026-09-05T12:00:00+09:00', 'business_date' => '2026-09-05',
            'items' => [['purchase_item_id' => $item->id, 'quantity' => '6.000', 'unit_price' => '100.0000']],
        ])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/receipts/{$secondId}/confirm")->assertOk();
        $received = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertSame('10.000', $received['current_stock']);
        $this->assertSame('0.000', $received['open_purchase_quantity']);
        $this->assertSame('10.000', $received['available_stock']);
    }

    public function test_waste_is_not_used_as_expected_demand(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['safety_stock' => '0.000']);
        $this->sale($ingredient, $user, '-3.000', '2026-08-30');
        StockMovement::query()->create([
            'ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::Waste, 'quantity' => '-100.000', 'unit_cost' => '1.0000',
            'reference_type' => 'MARKET_BUY_TEST', 'reference_id' => random_int(1, 999999999), 'occurred_at' => now(), 'business_date' => '2026-08-30',
            'reason' => 'test waste', 'created_by' => $user->id,
        ]);
        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);

        $this->assertSame('0.100', $row['expected_daily_usage']);
        $this->assertSame('3.000', $row['usage_30_days']);
    }
}
