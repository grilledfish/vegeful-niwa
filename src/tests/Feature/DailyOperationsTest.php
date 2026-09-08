<?php

namespace Tests\Feature;

use App\Enums\InventoryDocumentStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReceiptStatus;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\InventoryCount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemCost;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Waste;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyOperationsTest extends TestCase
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

    private function movement(Ingredient $ingredient, string $quantity, string $date, StockMovementType $type, ?int $createdBy = null): void
    {
        StockMovement::query()->create([
            'ingredient_id' => $ingredient->id,
            'movement_type' => $type,
            'quantity' => $quantity,
            'unit_cost' => '100.0000',
            'reference_type' => 'DAILY_OPERATIONS_TEST',
            'reference_id' => random_int(1, 999999999),
            'occurred_at' => CarbonImmutable::parse($date.' 12:00:00', 'Asia/Tokyo')->utc(),
            'business_date' => $date,
            'reason' => '日次テスト',
            'created_by' => $createdBy,
        ]);
    }

    public function test_daily_summary_reuses_sales_and_inventory_truth_and_counts_unprocessed_documents(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '100.0000', 'safety_stock' => '8.000']);
        $this->movement($ingredient, '10.000', '2026-09-08', StockMovementType::Purchase, $user->id);
        $this->movement($ingredient, '-2.000', '2026-09-08', StockMovementType::Sale, $user->id);
        $this->movement($ingredient, '-1.000', '2026-09-08', StockMovementType::Waste, $user->id);

        $product = Product::factory()->create();
        $sale = Sale::factory()->create([
            'sold_at' => CarbonImmutable::parse('2026-09-08 10:00:00', 'Asia/Tokyo')->utc(),
            'status' => SaleStatus::Confirmed,
            'confirmed_by' => $user->id,
            'confirmed_at' => now(),
        ]);
        $saleItem = SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id, 'quantity' => '2.000', 'amount' => '1000.00']);
        SaleItemCost::factory()->create(['sale_item_id' => $saleItem->id, 'ingredient_id' => $ingredient->id, 'quantity' => '2.000', 'unit_cost' => '200.0000', 'cost' => '400.00']);

        $purchase = Purchase::factory()->create(['purchase_date' => '2026-09-08', 'status' => PurchaseStatus::Ordered, 'total_amount' => '1500.00']);
        $purchaseItem = PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => '10.000', 'unit_price' => '100.0000', 'amount' => '1000.00']);
        $receipt = Receipt::query()->create(['receipt_no' => 'RC-DAILY-1', 'purchase_id' => $purchase->id, 'received_at' => now(), 'business_date' => '2026-09-08', 'status' => ReceiptStatus::Confirmed, 'received_by' => $user->id]);
        ReceiptItem::query()->create(['receipt_id' => $receipt->id, 'purchase_item_id' => $purchaseItem->id, 'ingredient_id' => $ingredient->id, 'quantity' => '8.000', 'unit' => $ingredient->base_unit, 'unit_cost' => '100.0000', 'inspection_loss_quantity' => '2.000', 'inspection_loss_reason' => 'DAMAGE']);

        Waste::query()->create(['waste_no' => 'WS-DAILY-1', 'ingredient_id' => $ingredient->id, 'quantity' => '1.000', 'unit' => $ingredient->base_unit, 'unit_cost' => '30.0000', 'cost' => '30.00', 'reason_code' => 'DAMAGE', 'business_date' => '2026-09-08', 'wasted_at' => now(), 'status' => InventoryDocumentStatus::Confirmed, 'created_by' => $user->id]);
        Purchase::factory()->create(['purchase_date' => '2026-09-08', 'status' => PurchaseStatus::Draft]);
        Receipt::query()->create(['receipt_no' => 'RC-DAILY-2', 'purchase_id' => $purchase->id, 'received_at' => now(), 'business_date' => '2026-09-08', 'status' => ReceiptStatus::Draft, 'received_by' => $user->id]);
        Sale::factory()->create(['sold_at' => CarbonImmutable::parse('2026-09-08 15:00:00', 'Asia/Tokyo')->utc(), 'status' => SaleStatus::Draft]);
        Waste::query()->create(['waste_no' => 'WS-DAILY-2', 'ingredient_id' => $ingredient->id, 'quantity' => '1.000', 'unit' => $ingredient->base_unit, 'unit_cost' => '30.0000', 'cost' => '30.00', 'reason_code' => 'DAMAGE', 'business_date' => '2026-09-08', 'wasted_at' => now(), 'status' => InventoryDocumentStatus::Draft, 'created_by' => $user->id]);
        InventoryCount::query()->create(['count_batch_no' => 'COUNT-DAILY-1', 'business_date' => '2026-09-08', 'counted_at' => now(), 'status' => InventoryDocumentStatus::Draft, 'counted_by' => $user->id]);

        $response = $this->actingAs($user)->getJson('/api/dashboard/daily-operations?business_date=2026-09-08')->assertOk();
        $response->assertJsonPath('data.business_date', '2026-09-08')
            ->assertJsonPath('data.sales.amount', '1000.00')
            ->assertJsonPath('data.sales.cost', '400.00')
            ->assertJsonPath('data.sales.gross_profit', '600.00')
            ->assertJsonPath('data.sales.gross_margin_percent', '60.00')
            ->assertJsonPath('data.purchases.ordered_amount', '1500.00')
            ->assertJsonPath('data.purchases.received_amount', '800.00')
            ->assertJsonPath('data.waste.cost', '30.00')
            ->assertJsonPath('data.inventory.negative_count', 0)
            ->assertJsonPath('data.inventory.zero_count', 0)
            ->assertJsonPath('data.inventory.below_safety_stock_count', 1)
            ->assertJsonPath('data.unprocessed.purchase_count', 1)
            ->assertJsonPath('data.unprocessed.receipt_count', 1)
            ->assertJsonPath('data.unprocessed.sale_count', 1)
            ->assertJsonPath('data.unprocessed.waste_count', 1)
            ->assertJsonPath('data.unprocessed.inventory_count', 1)
            ->assertJsonPath('data.unprocessed.total_count', 5);
    }

    public function test_business_date_uses_jst_half_open_boundary_and_excludes_drafts_and_cancelled_sales(): void
    {
        $user = $this->user();
        $product = Product::factory()->create();
        foreach ([['2026-09-07 23:59:59', '100.00', SaleStatus::Confirmed], ['2026-09-08 00:00:00', '200.00', SaleStatus::Confirmed], ['2026-09-08 23:59:59', '300.00', SaleStatus::Cancelled], ['2026-09-09 00:00:00', '400.00', SaleStatus::Confirmed]] as [$at, $amount, $status]) {
            $sale = Sale::factory()->create(['sold_at' => CarbonImmutable::parse($at, 'Asia/Tokyo')->utc(), 'status' => $status]);
            $item = SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id, 'amount' => $amount]);
            SaleItemCost::factory()->create(['sale_item_id' => $item->id, 'cost' => '10.00']);
        }

        $this->actingAs($user)->getJson('/api/dashboard/daily-operations?business_date=2026-09-08')->assertOk()
            ->assertJsonPath('data.sales.amount', '200.00');
    }

    public function test_daily_operations_requires_dashboard_permission_and_valid_date(): void
    {
        $this->getJson('/api/dashboard/daily-operations')->assertUnauthorized();
        $this->actingAs($this->user('INPUT'))->getJson('/api/dashboard/daily-operations')->assertForbidden();
        $this->actingAs($this->user())->getJson('/api/dashboard/daily-operations?business_date=2026/09/08')->assertUnprocessable()->assertJsonValidationErrors('business_date');
        $this->actingAs($this->user())->getJson('/api/dashboard/daily-operations?business_date=2026-09-08')->assertOk();
    }
}
