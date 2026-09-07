<?php

namespace Tests\Feature;

use App\Enums\InventoryDocumentStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReceiptStatus;
use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\InventoryAdjustment;
use App\Models\InventoryCount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Receipt;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Waste;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConfirmedTransactionReversalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', 'ADMIN')->firstOrFail());

        return $user;
    }

    private function receiptFixture(string $quantity = '10.000', string $loss = '0.000'): array
    {
        $creator = User::factory()->create();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '100.0000']);
        $purchase = Purchase::factory()->create(['status' => PurchaseStatus::Ordered, 'created_by' => $creator->id]);
        $item = PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => '10.000', 'unit_price' => '120.0000']);
        $user = $this->admin();
        $receiptId = $this->actingAs($user)->postJson('/api/receipts', ['purchase_id' => $purchase->id, 'received_at' => '2026-09-08T10:00:00+09:00', 'business_date' => '2026-09-08', 'items' => [['purchase_item_id' => $item->id, 'quantity' => $quantity, 'unit_price' => '120.0000', 'inspection_loss_quantity' => $loss, 'inspection_loss_reason' => $loss === '0.000' ? null : 'DAMAGE']]])->assertCreated()->json('data.id');
        $receipt = Receipt::findOrFail($receiptId);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();

        return [$user, $purchase, $item, $receipt, $ingredient];
    }

    private function saleFixture(): array
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '160.0000']);
        $this->seedStock($ingredient, $user, '10.000');
        $recipe = Recipe::factory()->create(['type' => RecipeType::Standard, 'created_by' => $user->id]);
        $version = RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'published_at' => now(), 'created_by' => $user->id]);
        RecipeVersionItem::factory()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => '1.000']);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id, 'selling_price' => '300.00']);
        $saleId = $this->actingAs($user)->postJson('/api/sales', ['sold_at' => '2026-09-08T09:00:00+09:00'])->assertCreated()->json('data.id');
        $sale = Sale::findOrFail($saleId);
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => '3.333'])->assertCreated();
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk();

        return [$user, $sale->fresh(), $ingredient];
    }

    private function seedStock(Ingredient $ingredient, User $user, string $quantity): StockMovement
    {
        return StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::Adjustment, 'quantity' => $quantity, 'unit_cost' => $ingredient->moving_avg_cost, 'reference_type' => 'TEST', 'reference_id' => random_int(1, 999999), 'occurred_at' => now()->subMinute(), 'business_date' => '2026-09-08', 'reason' => 'テスト初期在庫', 'created_by' => $user->id]);
    }

    private function createAdjustment(User $user, Ingredient $ingredient, string $quantity): InventoryAdjustment
    {
        $id = $this->actingAs($user)->postJson('/api/inventory-adjustments', ['ingredient_id' => $ingredient->id, 'quantity' => $quantity, 'business_date' => '2026-09-08', 'occurred_at' => '2026-09-08T08:00:00+09:00', 'reason' => 'テスト調整'])->assertCreated()->json('data.id');

        return InventoryAdjustment::findOrFail($id);
    }

    public function test_receipt_reverse_keeps_original_and_restores_stock_and_cost(): void
    {
        [$user, $purchase, $item, $receipt, $ingredient] = $this->receiptFixture();
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/reverse", ['reason' => '入力誤り'], ['Idempotency-Key' => 'reverse-receipt-1'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->assertSame(ReceiptStatus::Cancelled, $receipt->fresh()->status);
        $this->assertSame(PurchaseStatus::Ordered, $purchase->fresh()->status);
        $this->assertSame('0.000', $item->fresh()->received_quantity);
        $this->assertSame('100.0000', $ingredient->fresh()->moving_avg_cost);
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'PURCHASE', 'quantity' => '10.000']);
        $originalId = StockMovement::query()->where('movement_type', StockMovementType::Purchase)->value('id');
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'PURCHASE_REVERSAL', 'quantity' => '-10.000', 'reversal_of_stock_movement_id' => $originalId]);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'RECEIPT', 'action' => 'REVERSE']);
    }

    public function test_loss_is_not_movement_and_is_restored_by_receipt_reverse(): void
    {
        [$user, $purchase, $item, $receipt] = $this->receiptFixture('9.500', '0.500');
        $this->assertDatabaseCount('stock_movements', 1);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/reverse", ['reason' => '検品訂正'], ['Idempotency-Key' => 'reverse-receipt-2'])->assertOk();
        $this->assertSame('0.000', $item->fresh()->received_quantity);
        $this->assertSame(PurchaseStatus::Ordered, $purchase->fresh()->status);
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'PURCHASE_REVERSAL', 'quantity' => '-9.500']);
        $this->assertDatabaseMissing('stock_movements', ['movement_type' => 'WASTE']);
    }

    public function test_receipt_reverse_is_idempotent_and_later_movement_is_rejected(): void
    {
        [$user, , , $receipt, $ingredient] = $this->receiptFixture();
        $response = $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/reverse", ['reason' => '訂正'], ['Idempotency-Key' => 'reverse-receipt-3']);
        $response->assertOk();
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/reverse", ['reason' => '訂正'], ['Idempotency-Key' => 'reverse-receipt-3'])->assertOk();
        $this->assertDatabaseCount('stock_movements', 2);
        [$user2, , , $receipt2, $ingredient2] = $this->receiptFixture();
        StockMovement::query()->create(['ingredient_id' => $ingredient2->id, 'movement_type' => StockMovementType::OtherOut, 'quantity' => '-1.000', 'unit_cost' => '100.0000', 'reference_type' => 'TEST', 'reference_id' => 1, 'occurred_at' => now(), 'business_date' => now()->toDateString(), 'reason' => '後続', 'created_by' => $user2->id]);
        $this->actingAs($user2)->postJson("/api/receipts/{$receipt2->id}/reverse", ['reason' => '禁止'], ['Idempotency-Key' => 'reverse-receipt-4'])->assertConflict();
        $this->assertDatabaseCount('stock_movements', 4);
    }

    public function test_reverse_requires_reason_and_permission(): void
    {
        [$user, , , $receipt] = $this->receiptFixture();
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/reverse", [], ['Idempotency-Key' => 'reverse-receipt-5'])->assertUnprocessable();
        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::query()->where('code', 'INPUT')->firstOrFail());
        $this->actingAs($viewer)->postJson("/api/receipts/{$receipt->id}/reverse", ['reason' => '禁止'], ['Idempotency-Key' => 'reverse-receipt-6'])->assertForbidden();
    }

    public function test_sale_reverse_preserves_cost_snapshot_stock_and_audit(): void
    {
        [$user, $sale, $ingredient] = $this->saleFixture();
        $original = StockMovement::query()->where('movement_type', StockMovementType::Sale)->sole();
        $beforeSale = $sale->fresh()->load('items.costs');
        $beforeCost = $beforeSale->items->first()->costs->first()->cost;
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/reverse", ['reason' => '販売入力訂正'], ['Idempotency-Key' => 'sale-reverse-1'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $reversal = StockMovement::query()->where('movement_type', StockMovementType::SaleReversal)->sole();
        $this->assertSame($original->id, $reversal->reversal_of_stock_movement_id);
        $this->assertSame(bcsub('0.000', $original->quantity, 3), $reversal->quantity);
        $afterStock = StockMovement::query()->where('ingredient_id', $ingredient->id)->get()->reduce(fn (string $sum, $movement): string => bcadd($sum, $movement->quantity, 3), '0.000');
        $this->assertSame('10.000', $afterStock);
        $afterSale = $sale->fresh()->load('items.costs');
        $this->assertSame($beforeCost, $afterSale->items->first()->costs->first()->cost);
        $this->assertSame('160.0000', $ingredient->fresh()->moving_avg_cost);
        $this->assertSame(SaleStatus::Cancelled, $afterSale->status);
        $this->assertSame(1, $this->app->make('db')->table('audit_logs')->where('auditable_type', 'SALE')->where('action', 'REVERSE')->count());
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/reverse", ['reason' => '別理由'], ['Idempotency-Key' => 'sale-reverse-2'])->assertConflict();
    }

    public function test_sale_reverse_replays_same_key_and_rejects_different_payload(): void
    {
        [$user, $sale] = $this->saleFixture();
        $headers = ['Idempotency-Key' => 'sale-replay-1'];
        $first = $this->actingAs($user)->postJson("/api/sales/{$sale->id}/reverse", ['reason' => '同一操作'], $headers)->assertOk();
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/reverse", ['reason' => '同一操作'], $headers)->assertOk()->assertHeader('Idempotency-Replayed', 'true');
        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertDatabaseCount('audit_logs', 4);
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/reverse", ['reason' => '別payload'], $headers)->assertConflict();
        $this->assertSame($first->json('data.id'), $sale->id);
    }

    public function test_waste_reverse_preserves_values_and_prevents_double_cancel(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '120.0000']);
        $initial = $this->seedStock($ingredient, $user, '10.000');
        $id = $this->actingAs($user)->postJson('/api/wastes', ['ingredient_id' => $ingredient->id, 'quantity' => '3.333', 'reason_code' => 'DAMAGE', 'business_date' => '2026-09-08', 'wasted_at' => '2026-09-08T10:00:00+09:00'])->assertCreated()->json('data.id');
        $waste = Waste::findOrFail($id);
        $this->actingAs($user)->postJson("/api/wastes/{$id}/confirm")->assertOk();
        $original = StockMovement::query()->where('movement_type', StockMovementType::Waste)->sole();
        $unitCost = $waste->fresh()->unit_cost;
        $cost = $waste->fresh()->cost;
        $this->actingAs($user)->postJson("/api/wastes/{$id}/reverse", ['reason' => '廃棄訂正'], ['Idempotency-Key' => 'waste-reverse-1'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $reversal = StockMovement::query()->where('movement_type', StockMovementType::WasteReversal)->sole();
        $this->assertSame($original->id, $reversal->reversal_of_stock_movement_id);
        $this->assertSame('3.333', $reversal->quantity);
        $this->assertSame($unitCost, $waste->fresh()->unit_cost);
        $this->assertSame($cost, $waste->fresh()->cost);
        $this->assertSame('10.000', StockMovement::query()->where('ingredient_id', $ingredient->id)->get()->reduce(fn (string $sum, $movement): string => bcadd($sum, $movement->quantity, 3), '0.000'));
        $this->assertSame('120.0000', $ingredient->fresh()->moving_avg_cost);
        $this->actingAs($user)->postJson("/api/wastes/{$id}/reverse", ['reason' => '二重'], ['Idempotency-Key' => 'waste-reverse-2'])->assertConflict();
        $this->assertSame(1, StockMovement::query()->where('movement_type', StockMovementType::WasteReversal)->count());
        $this->assertNotNull($initial->fresh());
    }

    public function test_inventory_count_reverse_handles_multiple_items_and_rolls_back_as_one_transaction(): void
    {
        $user = $this->admin();
        $first = Ingredient::factory()->create();
        $second = Ingredient::factory()->create();
        $this->seedStock($first, $user, '10.000');
        $this->seedStock($second, $user, '20.000');
        $payload = ['business_date' => '2026-09-08', 'counted_at' => '2026-09-08T11:00:00+09:00', 'items' => [['ingredient_id' => $first->id, 'actual_quantity' => '8.000'], ['ingredient_id' => $second->id, 'actual_quantity' => '22.000']]];
        $countId = $this->actingAs($user)->postJson('/api/inventory-counts', $payload)->assertCreated()->json('data.id');
        $count = InventoryCount::findOrFail($countId);
        $this->actingAs($user)->postJson("/api/inventory-counts/{$countId}/confirm")->assertOk();
        $originals = StockMovement::query()->where('movement_type', StockMovementType::Stocktake)->orderBy('id')->get();
        $this->assertCount(2, $originals);
        $before = ['10.000', '20.000'];
        $this->actingAs($user)->postJson("/api/inventory-counts/{$countId}/reverse", ['reason' => '棚卸訂正'], ['Idempotency-Key' => 'count-reverse-1'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $reversals = StockMovement::query()->where('movement_type', StockMovementType::StocktakeReversal)->orderBy('id')->get();
        $this->assertCount(2, $reversals);
        foreach ($reversals as $index => $reversal) {
            $this->assertSame($originals[$index]->id, $reversal->reversal_of_stock_movement_id);
            $this->assertSame(bcsub('0.000', $originals[$index]->quantity, 3), $reversal->quantity);
        }
        foreach ([$first, $second] as $index => $ingredient) {
            $this->assertSame($before[$index], StockMovement::query()->where('ingredient_id', $ingredient->id)->get()->reduce(fn (string $sum, $movement): string => bcadd($sum, $movement->quantity, 3), '0.000'));
        }

        $count2Id = $this->actingAs($user)->postJson('/api/inventory-counts', $payload)->assertCreated()->json('data.id');
        $count2 = InventoryCount::findOrFail($count2Id);
        $this->actingAs($user)->postJson("/api/inventory-counts/{$count2Id}/confirm")->assertOk();
        $count2Originals = StockMovement::query()->where('movement_type', StockMovementType::Stocktake)->whereIn('reference_id', $count2->items()->pluck('id'))->get();
        StockMovement::query()->create(['ingredient_id' => $first->id, 'movement_type' => StockMovementType::OtherOut, 'quantity' => '-1.000', 'unit_cost' => '0.0000', 'reference_type' => 'TEST', 'reference_id' => 999, 'occurred_at' => '2026-09-09 00:00:00', 'business_date' => '2026-09-09', 'reason' => '後続', 'created_by' => $user->id]);
        $this->actingAs($user)->postJson("/api/inventory-counts/{$count2Id}/reverse", ['reason' => '拒否'], ['Idempotency-Key' => 'count-reverse-2'])->assertConflict();
        $this->assertSame(2, StockMovement::query()->where('movement_type', StockMovementType::StocktakeReversal)->count());
        $this->assertSame(InventoryDocumentStatus::Confirmed, $count2->fresh()->status);
        $this->assertCount(2, $count2Originals);
    }

    public function test_inventory_adjustment_positive_and_negative_reverse_exactly(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create();
        $positive = $this->createAdjustment($user, $ingredient, '10.000');
        $positiveMovement = StockMovement::query()->where('reference_type', 'INVENTORY_ADJUSTMENT')->where('reference_id', $positive->id)->sole();
        $this->actingAs($user)->postJson("/api/inventory-adjustments/{$positive->id}/reverse", ['reason' => '正数訂正'], ['Idempotency-Key' => 'adjustment-reverse-1'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $positiveReverse = StockMovement::query()->where('movement_type', StockMovementType::AdjustmentReversal)->sole();
        $this->assertSame('-10.000', $positiveReverse->quantity);
        $this->assertSame($positiveMovement->id, $positiveReverse->reversal_of_stock_movement_id);
        $this->assertSame('0.000', StockMovement::query()->where('ingredient_id', $ingredient->id)->get()->reduce(fn (string $sum, $movement): string => bcadd($sum, $movement->quantity, 3), '0.000'));
        $this->actingAs($user)->postJson("/api/inventory-adjustments/{$positive->id}/reverse", ['reason' => '二重'], ['Idempotency-Key' => 'adjustment-reverse-2'])->assertConflict();

        $negative = $this->createAdjustment($user, $ingredient, '-5.000');
        $this->actingAs($user)->postJson("/api/inventory-adjustments/{$negative->id}/reverse", ['reason' => '負数訂正'], ['Idempotency-Key' => 'adjustment-reverse-3'])->assertOk();
        $negativeReverse = StockMovement::query()->where('movement_type', StockMovementType::AdjustmentReversal)->orderByDesc('id')->firstOrFail();
        $this->assertSame('5.000', $negativeReverse->quantity);
        $this->assertSame('0.000', StockMovement::query()->where('ingredient_id', $ingredient->id)->get()->reduce(fn (string $sum, $movement): string => bcadd($sum, $movement->quantity, 3), '0.000'));
    }

    public function test_adjustment_reverse_rejects_resulting_negative_stock_and_keeps_state(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create();
        $adjustment = $this->createAdjustment($user, $ingredient, '10.000');
        $movement = StockMovement::query()->where('movement_type', StockMovementType::Adjustment)->sole();
        StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::OtherOut, 'quantity' => '-6.000', 'unit_cost' => '0.0000', 'reference_type' => 'TEST', 'reference_id' => 123, 'occurred_at' => now(), 'business_date' => '2026-09-08', 'reason' => '消費', 'created_by' => $user->id]);
        $this->actingAs($user)->postJson("/api/inventory-adjustments/{$adjustment->id}/reverse", ['reason' => '在庫不足'], ['Idempotency-Key' => 'adjustment-reverse-4'])->assertConflict();
        $this->assertSame('10.000', $movement->fresh()->quantity);
        $this->assertSame('4.000', StockMovement::query()->where('ingredient_id', $ingredient->id)->get()->reduce(fn (string $sum, $row): string => bcadd($sum, $row->quantity, 3), '0.000'));
        $this->assertSame('CONFIRMED', $adjustment->fresh()->status->value);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_reversal_foreign_key_is_unique_and_decimal_sign_is_exact(): void
    {
        [$user, , , $receipt] = $this->receiptFixture('3.333');
        $original = StockMovement::query()->where('movement_type', StockMovementType::Purchase)->sole();
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/reverse", ['reason' => '精度'], ['Idempotency-Key' => 'unique-reversal-1'])->assertOk();
        $reversal = StockMovement::query()->where('movement_type', StockMovementType::PurchaseReversal)->sole();
        $this->assertSame('-3.333', $reversal->quantity);
        $this->expectException(QueryException::class);
        StockMovement::query()->create(['ingredient_id' => $original->ingredient_id, 'movement_type' => StockMovementType::PurchaseReversal, 'quantity' => '-3.333', 'unit_cost' => $original->unit_cost, 'reference_type' => 'DUPLICATE', 'reference_id' => 1, 'reversal_of_stock_movement_id' => $original->id, 'occurred_at' => now(), 'business_date' => '2026-09-08', 'created_by' => $user->id]);
    }

    public function test_waste_count_and_adjustment_reversals_replay_without_duplicates(): void
    {
        $user = $this->admin();
        $wasteIngredient = Ingredient::factory()->create();
        $this->seedStock($wasteIngredient, $user, '5.000');
        $wasteId = $this->actingAs($user)->postJson('/api/wastes', ['ingredient_id' => $wasteIngredient->id, 'quantity' => '1.000', 'reason_code' => 'DAMAGE', 'business_date' => '2026-09-08', 'wasted_at' => '2026-09-08T10:00:00+09:00'])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/wastes/{$wasteId}/confirm")->assertOk();
        $headers = ['Idempotency-Key' => 'waste-replay-1'];
        $this->actingAs($user)->postJson("/api/wastes/{$wasteId}/reverse", ['reason' => '再送'], $headers)->assertOk();
        $this->actingAs($user)->postJson("/api/wastes/{$wasteId}/reverse", ['reason' => '再送'], $headers)->assertOk();
        $this->assertSame(1, StockMovement::query()->where('movement_type', StockMovementType::WasteReversal)->count());

        $countIngredient = Ingredient::factory()->create();
        $this->seedStock($countIngredient, $user, '5.000');
        $countId = $this->actingAs($user)->postJson('/api/inventory-counts', ['business_date' => '2026-09-08', 'counted_at' => '2026-09-08T11:00:00+09:00', 'items' => [['ingredient_id' => $countIngredient->id, 'actual_quantity' => '4.000']]])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/inventory-counts/{$countId}/confirm")->assertOk();
        $headers = ['Idempotency-Key' => 'count-replay-1'];
        $this->actingAs($user)->postJson("/api/inventory-counts/{$countId}/reverse", ['reason' => '再送'], $headers)->assertOk();
        $this->actingAs($user)->postJson("/api/inventory-counts/{$countId}/reverse", ['reason' => '再送'], $headers)->assertOk();
        $this->assertSame(1, StockMovement::query()->where('movement_type', StockMovementType::StocktakeReversal)->count());

        $adjustment = $this->createAdjustment($user, Ingredient::factory()->create(), '3.333');
        $headers = ['Idempotency-Key' => 'adjustment-replay-1'];
        $this->actingAs($user)->postJson("/api/inventory-adjustments/{$adjustment->id}/reverse", ['reason' => '再送'], $headers)->assertOk();
        $this->actingAs($user)->postJson("/api/inventory-adjustments/{$adjustment->id}/reverse", ['reason' => '再送'], $headers)->assertOk();
        $this->assertSame(1, StockMovement::query()->where('movement_type', StockMovementType::AdjustmentReversal)->count());
    }

    public function test_reverse_permissions_match_each_operation_policy(): void
    {
        [$admin, $sale] = $this->saleFixture();
        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::query()->where('code', 'INPUT')->firstOrFail());
        $this->actingAs($viewer)->postJson("/api/sales/{$sale->id}/reverse", ['reason' => '拒否'], ['Idempotency-Key' => 'permission-sale'])->assertForbidden();
        $ingredient = Ingredient::factory()->create();
        $wasteId = $this->actingAs($admin)->postJson('/api/wastes', ['ingredient_id' => $ingredient->id, 'quantity' => '1.000', 'reason_code' => 'DAMAGE', 'business_date' => '2026-09-08', 'wasted_at' => '2026-09-08T10:00:00+09:00'])->assertCreated()->json('data.id');
        $this->actingAs($admin)->postJson("/api/wastes/{$wasteId}/confirm")->assertOk();
        $this->actingAs($viewer)->postJson("/api/wastes/{$wasteId}/reverse", ['reason' => '拒否'], ['Idempotency-Key' => 'permission-waste'])->assertForbidden();
        $countIngredient = Ingredient::factory()->create();
        $countId = $this->actingAs($admin)->postJson('/api/inventory-counts', ['business_date' => '2026-09-08', 'counted_at' => '2026-09-08T11:00:00+09:00', 'items' => [['ingredient_id' => $countIngredient->id, 'actual_quantity' => '1.000']]])->assertCreated()->json('data.id');
        $this->actingAs($admin)->postJson("/api/inventory-counts/{$countId}/confirm")->assertOk();
        $this->actingAs($viewer)->postJson("/api/inventory-counts/{$countId}/reverse", ['reason' => '拒否'], ['Idempotency-Key' => 'permission-count'])->assertForbidden();
        $adjustment = $this->createAdjustment($admin, Ingredient::factory()->create(), '1.000');
        $this->actingAs($viewer)->postJson("/api/inventory-adjustments/{$adjustment->id}/reverse", ['reason' => '拒否'], ['Idempotency-Key' => 'permission-adjustment'])->assertForbidden();
    }
}
