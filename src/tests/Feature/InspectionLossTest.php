<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\ReceiptStatus;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InspectionLossTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', 'BUYER')->firstOrFail());

        return $user;
    }

    private function purchase(string $quantity = '10.000'): array
    {
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '100.0000']);
        $purchase = Purchase::factory()->create(['status' => PurchaseStatus::Ordered]);
        $item = PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => $quantity, 'unit_price' => '100.0000', 'amount' => '1000.00', 'received_quantity' => '0.000']);

        return [$purchase, $item, $ingredient];
    }

    private function receipt(User $user, Purchase $purchase, PurchaseItem $item, string $quantity, string $loss = '0.000', ?string $reason = null): Receipt
    {
        $id = $this->actingAs($user)->postJson('/api/receipts', [
            'purchase_id' => $purchase->id, 'received_at' => '2026-09-07T10:00:00+09:00', 'business_date' => '2026-09-07',
            'items' => [['purchase_item_id' => $item->id, 'quantity' => $quantity, 'unit_price' => '120.0000', 'inspection_loss_quantity' => $loss, 'inspection_loss_reason' => $reason]],
        ])->assertCreated()->json('data.id');

        return Receipt::findOrFail($id);
    }

    public function test_full_receipt_is_received_and_exposes_zero_loss(): void
    {
        [$purchase, $item, $ingredient] = $this->purchase();
        $user = $this->user();
        $receipt = $this->receipt($user, $purchase, $item, '10.000');

        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk()->assertJsonPath('data.purchase.status', 'RECEIVED')->assertJsonPath('data.items.0.inspection_loss_quantity', '0.000');
        $this->assertSame('10.000', $item->fresh()->received_quantity);
        $this->assertSame('10.000', $ingredient->fresh()->stockMovements()->first()->quantity);
    }

    public function test_partial_receipt_keeps_remaining_quantity(): void
    {
        [$purchase, $item] = $this->purchase();
        $user = $this->user();
        $receipt = $this->receipt($user, $purchase, $item, '4.000');

        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk()->assertJsonPath('data.purchase.status', 'PARTIAL');
        $this->actingAs($user)->getJson("/api/purchases/{$purchase->id}")->assertOk()->assertJsonPath('data.items.0.remaining_quantity', '6.000');
    }

    public function test_received_and_loss_complete_the_purchase_without_waste(): void
    {
        [$purchase, $item, $ingredient] = $this->purchase();
        $user = $this->user();
        $receipt = $this->receipt($user, $purchase, $item, '9.500', '0.500', 'SPOILAGE');

        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk()->assertJsonPath('data.purchase.status', 'RECEIVED')->assertJsonPath('data.items.0.inspection_loss_rate', '5.00');
        $this->assertSame('9.500', $item->fresh()->received_quantity);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'PURCHASE', 'quantity' => 9.5]);
        $this->assertDatabaseMissing('stock_movements', ['movement_type' => 'WASTE']);
        $this->assertSame(ReceiptStatus::Confirmed, $receipt->fresh()->status);
        $this->assertSame('120.0000', $ingredient->fresh()->moving_avg_cost);
    }

    public function test_partial_receipt_and_loss_leave_only_unaccounted_quantity(): void
    {
        [$purchase, $item, $ingredient] = $this->purchase();
        $user = $this->user();
        $receipt = $this->receipt($user, $purchase, $item, '4.000', '0.500', 'DAMAGE');
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk()->assertJsonPath('data.purchase.status', 'PARTIAL');

        $row = collect($this->actingAs($user)->getJson('/api/reorder-suggestions/ingredients')->json('data'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertSame('5.500', $row['open_purchase_quantity']);
        $this->assertSame('4.000', $row['current_stock']);
        $this->assertSame('9.500', $row['available_stock']);
    }

    public function test_loss_only_receipt_completes_without_stock_movement(): void
    {
        [$purchase, $item, $ingredient] = $this->purchase();
        $user = $this->user();
        $receipt = $this->receipt($user, $purchase, $item, '0.000', '10.000', 'SPOILAGE');
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk()->assertJsonPath('data.purchase.status', 'RECEIVED');

        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame(0, $ingredient->fresh()->stockMovements()->count());
    }

    public function test_received_plus_loss_cannot_exceed_purchase_quantity(): void
    {
        [$purchase, $item] = $this->purchase();
        $user = $this->user();
        $receipt = $this->receipt($user, $purchase, $item, '9.500', '0.501', 'DAMAGE');
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertUnprocessable();
        $this->assertSame(ReceiptStatus::Draft, $receipt->fresh()->status);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_loss_quantity_and_reason_are_validated(): void
    {
        [$purchase, $item] = $this->purchase();
        $user = $this->user();
        $this->actingAs($user)->postJson('/api/receipts', [
            'purchase_id' => $purchase->id, 'received_at' => '2026-09-07T10:00:00+09:00', 'business_date' => '2026-09-07',
            'items' => [['purchase_item_id' => $item->id, 'quantity' => '1.000', 'unit_price' => '120.0000', 'inspection_loss_quantity' => '-0.001', 'inspection_loss_reason' => 'INVALID']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.inspection_loss_quantity', 'items.0.inspection_loss_reason']);
    }

    public function test_confirmed_receipt_loss_is_immutable(): void
    {
        [$purchase, $item] = $this->purchase();
        $user = $this->user();
        $receipt = $this->receipt($user, $purchase, $item, '9.500', '0.500', 'SPOILAGE');
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();
        $this->actingAs($user)->putJson("/api/receipts/{$receipt->id}", [])->assertUnprocessable();
        $this->assertSame('0.500', $receipt->fresh()->items->first()->inspection_loss_quantity);
    }

    public function test_purchase_resource_reports_accounted_loss_and_remaining_quantity(): void
    {
        [$purchase, $item] = $this->purchase();
        $user = $this->user();
        $receipt = $this->receipt($user, $purchase, $item, '4.000', '0.500', 'WEIGHT_DIFFERENCE');
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();
        $this->actingAs($user)->getJson("/api/purchases/{$purchase->id}")->assertOk()->assertJsonPath('data.items.0.received_quantity', '4.000')->assertJsonPath('data.items.0.inspection_loss_quantity', '0.500')->assertJsonPath('data.items.0.accounted_quantity', '4.500')->assertJsonPath('data.items.0.remaining_quantity', '5.500');
    }
}
