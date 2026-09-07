<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdempotencyTest extends TestCase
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

    private function purchase(string $status = 'DRAFT'): array
    {
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '50.0000']);
        $purchase = Purchase::factory()->create(['supplier_id' => $supplier->id, 'status' => $status]);
        $item = PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => '10.000', 'unit_price' => '100.0000', 'amount' => '1000.00']);

        return [$purchase, $item, $ingredient];
    }

    public function test_target_endpoint_requires_idempotency_key(): void
    {
        [$purchase] = $this->purchase();

        $this->actingAs($this->user())->postJson("/api/purchases/{$purchase->id}/order", [], ['Idempotency-Key' => ''])->assertUnprocessable();
        $this->assertDatabaseCount('idempotency_keys', 0);
    }

    public function test_same_key_replays_purchase_confirmation_without_duplicate_audit(): void
    {
        [$purchase] = $this->purchase();
        $user = $this->user();
        $headers = ['Idempotency-Key' => 'purchase-replay-001'];

        $first = $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/order", [], $headers)->assertOk();
        $second = $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/order", [], $headers)->assertOk()->assertHeader('Idempotency-Replayed', 'true');

        $this->assertSame($first->json(), $second->json());
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('idempotency_keys', ['operation' => 'PURCHASE_CONFIRM', 'status' => 'COMPLETED', 'response_status' => 200]);
    }

    public function test_same_key_with_different_payload_is_rejected(): void
    {
        [$purchase] = $this->purchase();
        $user = $this->user();
        $headers = ['Idempotency-Key' => 'purchase-cancel-001'];

        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/cancel", ['reason' => '市場都合'], $headers)->assertOk();
        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/cancel", ['reason' => '入力訂正'], $headers)->assertConflict();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_same_key_replays_receipt_without_duplicate_stock_loss_or_cost(): void
    {
        [$purchase, $item, $ingredient] = $this->purchase('ORDERED');
        $user = $this->user();
        $receipt = Receipt::factory()->create(['purchase_id' => $purchase->id, 'received_by' => $user->id]);
        $receipt->items()->create(['purchase_item_id' => $item->id, 'ingredient_id' => $ingredient->id, 'quantity' => '9.500', 'unit' => 'kg', 'unit_cost' => '100.0000', 'inspection_loss_quantity' => '0.500', 'inspection_loss_reason' => 'DAMAGE']);
        $headers = ['Idempotency-Key' => 'receipt-replay-001'];

        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm", [], $headers)->assertOk();
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm", [], $headers)->assertOk()->assertHeader('Idempotency-Replayed', 'true');

        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame('9.500', $item->fresh()->received_quantity);
        $this->assertSame('100.0000', $ingredient->fresh()->moving_avg_cost);
        $this->assertSame(1, AuditLog::query()->where('auditable_type', 'RECEIPT')->where('action', 'CONFIRM')->count());
    }

    public function test_same_key_replays_inventory_adjustment_once(): void
    {
        $ingredient = Ingredient::factory()->create();
        $user = $this->user('ADMIN');
        $payload = ['ingredient_id' => $ingredient->id, 'quantity' => '10.000', 'business_date' => '2026-09-08', 'occurred_at' => '2026-09-08T10:00:00+09:00', 'reason' => '棚差調整'];
        $headers = ['Idempotency-Key' => 'adjustment-replay-001'];

        $this->actingAs($user)->postJson('/api/inventory-adjustments', $payload, $headers)->assertCreated();
        $this->actingAs($user)->postJson('/api/inventory-adjustments', $payload, $headers)->assertCreated()->assertHeader('Idempotency-Replayed', 'true');

        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('inventory_adjustments', 1);
    }

    public function test_same_key_can_be_used_by_another_user(): void
    {
        [$purchase] = $this->purchase();
        $first = $this->user();
        $second = $this->user();
        $headers = ['Idempotency-Key' => 'same-key-different-user'];

        $this->actingAs($first)->postJson("/api/purchases/{$purchase->id}/order", [], $headers)->assertOk();
        $this->actingAs($second)->postJson("/api/purchases/{$purchase->id}/order", [], $headers)->assertConflict();
        $this->assertDatabaseCount('idempotency_keys', 2);
    }

    public function test_failed_business_transaction_is_not_completed_and_can_be_retried(): void
    {
        $supplier = Supplier::factory()->create();
        $purchase = Purchase::factory()->create(['supplier_id' => $supplier->id]);
        $user = $this->user();
        $headers = ['Idempotency-Key' => 'retry-after-failure-001'];

        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/order", [], $headers)->assertConflict();
        $this->assertDatabaseHas('idempotency_keys', ['idempotency_key' => 'retry-after-failure-001', 'status' => 'FAILED']);
        PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => Ingredient::factory()->create()->id, 'ordered_quantity' => '1.000', 'unit_price' => '10.0000']);
        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/order", [], $headers)->assertOk();
        $this->assertDatabaseHas('idempotency_keys', ['idempotency_key' => 'retry-after-failure-001', 'status' => 'COMPLETED']);
    }
}
