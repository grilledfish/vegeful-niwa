<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\ReceiptStatus;
use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class ReceiptConfirmationTest extends TestCase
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

    private function orderedPurchase(array $lines = []): array
    {
        $creator = User::factory()->create();
        $purchase = Purchase::factory()->create(['status' => PurchaseStatus::Ordered, 'created_by' => $creator->id]);
        $lines = $lines ?: [['ingredient' => Ingredient::factory()->create(), 'quantity' => '10.000', 'unit_price' => '100.0000']];
        $items = collect($lines)->map(fn (array $line) => PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $line['ingredient']->id, 'ordered_quantity' => $line['quantity'], 'unit_price' => $line['unit_price'], 'amount' => '1000.00', 'received_quantity' => $line['received'] ?? '0.000']));

        return [$purchase, $items];
    }

    private function payload(Purchase $purchase, $items, array $quantities = [], array $prices = []): array
    {
        return ['purchase_id' => $purchase->id, 'received_at' => '2026-09-04T10:00:00+09:00', 'business_date' => '2026-09-04', 'remarks' => '検品済み', 'items' => $items->values()->map(fn (PurchaseItem $item, int $index) => ['purchase_item_id' => $item->id, 'quantity' => $quantities[$index] ?? '5.000', 'unit_price' => $prices[$index] ?? '120.0000'])->all()];
    }

    private function createReceipt(User $user, Purchase $purchase, $items, array $quantities = [], array $prices = []): Receipt
    {
        $id = $this->actingAs($user)->postJson('/api/receipts', $this->payload($purchase, $items, $quantities, $prices))->assertCreated()->json('data.id');

        return Receipt::findOrFail($id);
    }

    public function test_receipt_can_be_registered_with_multiple_lines(): void
    {
        [$purchase, $items] = $this->orderedPurchase([['ingredient' => Ingredient::factory()->create(), 'quantity' => '10.000', 'unit_price' => '10.0000'], ['ingredient' => Ingredient::factory()->create(), 'quantity' => '20.000', 'unit_price' => '20.0000']]);
        $this->actingAs($this->user('INPUT'))->postJson('/api/receipts', $this->payload($purchase, $items, ['2.500', '3.125']))->assertCreated()->assertJsonPath('data.status', 'DRAFT')->assertJsonCount(2, 'data.items')->assertJsonPath('data.items.1.quantity', '3.125');
    }

    public function test_draft_receipt_can_be_updated(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $user = $this->user('INPUT');
        $receipt = $this->createReceipt($user, $purchase, $items);
        $this->actingAs($user)->putJson("/api/receipts/{$receipt->id}", $this->payload($purchase, $items, ['4.250'], ['130.0000']))->assertOk()->assertJsonPath('data.items.0.quantity', '4.250')->assertJsonPath('data.items.0.unit_price', '130.0000');
    }

    public function test_partial_receipt_creates_purchase_movement_and_updates_cumulative_quantity(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $user = $this->user('BUYER');
        $receipt = $this->createReceipt($user, $purchase, $items, ['4.000']);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk()->assertJsonPath('data.status', 'CONFIRMED')->assertJsonPath('data.purchase.status', 'PARTIAL');
        $this->assertSame('4.000', $items->first()->fresh()->received_quantity);
        $this->assertSame(PurchaseStatus::Partial, $purchase->fresh()->status);
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'PURCHASE', 'quantity' => 4, 'reference_type' => 'RECEIPT_ITEM']);
    }

    public function test_multiple_receipts_move_purchase_from_partial_to_received(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $user = $this->user();
        $first = $this->createReceipt($user, $purchase, $items, ['6.000']);
        $this->actingAs($user)->postJson("/api/receipts/{$first->id}/confirm")->assertOk();
        $second = $this->createReceipt($user, $purchase->fresh(), $items, ['4.000']);
        $this->actingAs($user)->postJson("/api/receipts/{$second->id}/confirm")->assertOk()->assertJsonPath('data.purchase.status', 'RECEIVED');
        $this->assertSame('10.000', $items->first()->fresh()->received_quantity);
        $this->assertSame(PurchaseStatus::Received, $purchase->fresh()->status);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_over_receipt_is_rejected_without_side_effects(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $user = $this->user();
        $receipt = $this->createReceipt($user, $purchase, $items, ['10.001']);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertUnprocessable();
        $this->assertSame(ReceiptStatus::Draft, $receipt->fresh()->status);
        $this->assertSame('0.000', $items->first()->fresh()->received_quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_double_confirmation_does_not_duplicate_any_updates(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $user = $this->user();
        $receipt = $this->createReceipt($user, $purchase, $items, ['5.000']);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();
        $cost = $items->first()->ingredient->fresh()->moving_avg_cost;
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertConflict();
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame('5.000', $items->first()->fresh()->received_quantity);
        $this->assertSame($cost, $items->first()->ingredient->fresh()->moving_avg_cost);
    }

    public function test_database_rejects_a_second_purchase_movement_for_the_same_receipt_item(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $user = $this->user();
        $receipt = $this->createReceipt($user, $purchase, $items, ['5.000']);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();
        $movement = StockMovement::query()->firstOrFail();

        $this->expectException(QueryException::class);
        StockMovement::query()->create([
            'ingredient_id' => $movement->ingredient_id, 'movement_type' => StockMovementType::Purchase,
            'quantity' => '5.000', 'unit_cost' => '120.0000', 'reference_type' => $movement->reference_type,
            'reference_id' => $movement->reference_id, 'occurred_at' => now(), 'business_date' => '2026-09-04',
            'created_by' => $user->id, 'created_at' => now(),
        ]);
    }

    public function test_same_reference_accepts_multiple_non_purchase_reversal_or_correction_movements(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $user = $this->user();
        $receipt = $this->createReceipt($user, $purchase, $items, ['5.000']);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();
        $movement = StockMovement::query()->firstOrFail();

        foreach ([1, 2] as $sequence) {
            StockMovement::query()->create([
                'ingredient_id' => $movement->ingredient_id, 'movement_type' => StockMovementType::Adjustment,
                'quantity' => '-1.000', 'unit_cost' => $movement->unit_cost, 'reference_type' => $movement->reference_type,
                'reference_id' => $movement->reference_id, 'occurred_at' => now(), 'business_date' => '2026-09-04',
                'reason' => "将来の逆移動・訂正{$sequence}", 'created_by' => $user->id, 'created_at' => now(),
            ]);
        }

        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertSame(2, StockMovement::query()->where('movement_type', 'ADJUSTMENT')->where('reference_type', 'RECEIPT_ITEM')->where('reference_id', $movement->reference_id)->count());
    }

    public function test_moving_average_uses_stock_movement_balance_with_decimal_precision(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '100.0000']);
        StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::Adjustment, 'quantity' => '10.000', 'unit_cost' => '100.0000', 'reference_type' => 'TEST_OPENING', 'reference_id' => 1, 'occurred_at' => now(), 'business_date' => '2026-09-04', 'created_by' => $user->id]);
        [$purchase, $items] = $this->orderedPurchase([['ingredient' => $ingredient, 'quantity' => '5.000', 'unit_price' => '160.0000']]);
        $receipt = $this->createReceipt($user, $purchase, $items, ['5.000'], ['160.0000']);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();
        $this->assertSame('120.0000', $ingredient->fresh()->moving_avg_cost);
        $this->actingAs($user)->getJson('/api/inventory')->assertOk()->assertJsonPath('data.0.current_stock', '15.000');
    }

    public function test_multiple_ingredients_are_updated_independently(): void
    {
        $first = Ingredient::factory()->create(['moving_avg_cost' => '10.0000']);
        $second = Ingredient::factory()->create(['moving_avg_cost' => '20.0000']);
        [$purchase, $items] = $this->orderedPurchase([['ingredient' => $first, 'quantity' => '2.000', 'unit_price' => '30.0000'], ['ingredient' => $second, 'quantity' => '3.000', 'unit_price' => '40.0000']]);
        $user = $this->user();
        $receipt = $this->createReceipt($user, $purchase, $items, ['2.000', '3.000'], ['30.0000', '40.0000']);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();
        $this->assertSame('30.0000', $first->fresh()->moving_avg_cost);
        $this->assertSame('40.0000', $second->fresh()->moving_avg_cost);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_inactive_ingredient_on_existing_order_can_be_received(): void
    {
        $ingredient = Ingredient::factory()->create(['active' => false]);
        [$purchase, $items] = $this->orderedPurchase([['ingredient' => $ingredient, 'quantity' => '1.000', 'unit_price' => '50.0000']]);
        $user = $this->user();
        $receipt = $this->createReceipt($user, $purchase, $items, ['1.000'], ['50.0000']);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();
        $this->assertSame('50.0000', $ingredient->fresh()->moving_avg_cost);
    }

    public function test_transaction_rolls_back_if_stock_movement_creation_fails(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $user = $this->user();
        $ingredient = $items->first()->ingredient;
        $oldCost = $ingredient->moving_avg_cost;
        $receipt = $this->createReceipt($user, $purchase, $items);
        Event::listen('eloquent.created: '.StockMovement::class, fn () => throw new RuntimeException('forced failure'));
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertServerError();
        $this->assertSame(ReceiptStatus::Draft, $receipt->fresh()->status);
        $this->assertSame('0.000', $items->first()->fresh()->received_quantity);
        $this->assertSame($oldCost, $ingredient->fresh()->moving_avg_cost);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_receipt_item_must_belong_to_selected_purchase(): void
    {
        [$purchase] = $this->orderedPurchase();
        [, $otherItems] = $this->orderedPurchase();
        $this->actingAs($this->user())->postJson('/api/receipts', $this->payload($purchase, $otherItems))->assertUnprocessable()->assertJsonValidationErrors('items.0.purchase_item_id');
    }

    public function test_only_ordered_or_partial_purchase_accepts_receipt(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $purchase->update(['status' => PurchaseStatus::Cancelled]);
        $this->actingAs($this->user())->postJson('/api/receipts', $this->payload($purchase, $items))->assertUnprocessable()->assertJsonValidationErrors('purchase_id');
    }

    public function test_confirmed_receipt_cannot_be_updated_or_cancelled_and_draft_can_be_cancelled(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $user = $this->user();
        $receipt = $this->createReceipt($user, $purchase, $items);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();
        $this->actingAs($user)->putJson("/api/receipts/{$receipt->id}", $this->payload($purchase, $items))->assertConflict();
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/cancel")->assertConflict();
        [$secondPurchase, $secondItems] = $this->orderedPurchase();
        $draft = $this->createReceipt($user, $secondPurchase, $secondItems);
        $this->actingAs($user)->postJson("/api/receipts/{$draft->id}/cancel", ['reason' => '誤入力'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
    }

    public function test_inventory_and_movement_history_are_derived_from_ledger(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $user = $this->user();
        $receipt = $this->createReceipt($user, $purchase, $items, ['2.125'], ['99.1234']);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();
        $ingredient = $items->first()->ingredient;
        $this->actingAs($user)->getJson("/api/ingredients/{$ingredient->id}/stock-movements")->assertOk()->assertJsonPath('data.0.quantity', '2.125')->assertJsonPath('data.0.unit_cost', '99.1234')->assertJsonPath('data.0.movement_type', 'PURCHASE');
    }

    public function test_authentication_and_roles_are_enforced(): void
    {
        $this->getJson('/api/receipts')->assertUnauthorized();
        $this->actingAs($this->user('USER'))->getJson('/api/receipts')->assertForbidden();
        [$purchase, $items] = $this->orderedPurchase();
        $reviewer = $this->user('REVIEWER');
        $this->actingAs($reviewer)->postJson('/api/receipts', $this->payload($purchase, $items))->assertForbidden();
    }

    public function test_no_delete_route_and_database_checks_are_enforced(): void
    {
        [$purchase, $items] = $this->orderedPurchase();
        $receipt = $this->createReceipt($this->user(), $purchase, $items);
        $this->actingAs($this->user())->deleteJson("/api/receipts/{$receipt->id}")->assertMethodNotAllowed();
        $this->expectException(QueryException::class);
        DB::table('receipt_items')->insert(['receipt_id' => $receipt->id, 'purchase_item_id' => $items->first()->id, 'ingredient_id' => $items->first()->ingredient_id, 'quantity' => 0, 'unit' => 'g', 'unit_cost' => 0]);
    }
}
