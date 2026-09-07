<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AuditLogService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['login_id' => strtolower($role).'01', 'display_name' => $role.'担当']);
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    public function test_only_admin_and_owner_can_list_and_show_audit_logs(): void
    {
        $this->getJson('/api/audit-logs')->assertUnauthorized();
        $admin = $this->user('ADMIN');
        $owner = $this->user('OWNER');
        $buyer = $this->user('BUYER');
        $this->actingAs($buyer)->getJson('/api/audit-logs')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/audit-logs')->assertOk();
        $this->actingAs($owner)->getJson('/api/audit-logs')->assertOk();
    }

    public function test_master_create_update_and_deactivate_capture_actor_and_values(): void
    {
        $user = $this->user('BUYER');
        $payload = ['ingredient_code' => 'ING-AUDIT', 'name' => '監査野菜', 'base_unit' => 'kg', 'standard_cost' => '160.0000', 'moving_avg_cost' => '160.0000', 'minimum_stock' => '1.000', 'safety_stock' => '2.000', 'active' => true];
        $ingredient = $this->actingAs($user)->postJson('/api/ingredients', $payload)->assertCreated()->json('data.id');
        $this->actingAs($user)->patchJson("/api/ingredients/{$ingredient}", ['name' => '更新野菜'])->assertOk();
        $this->actingAs($user)->patchJson("/api/ingredients/{$ingredient}", ['active' => false])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'INGREDIENT', 'auditable_id' => $ingredient, 'actor_login_id' => 'buyer01', 'action' => 'CREATE']);
        $update = AuditLog::query()->where('auditable_type', 'INGREDIENT')->where('auditable_id', $ingredient)->where('action', 'UPDATE')->firstOrFail();
        $this->assertSame('監査野菜', $update->before_values['name']);
        $this->assertSame('更新野菜', $update->after_values['name']);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'INGREDIENT', 'auditable_id' => $ingredient, 'action' => 'DEACTIVATE']);
    }

    public function test_purchase_and_receipt_confirmation_capture_decimal_and_loss_values(): void
    {
        $user = $this->user('BUYER');
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create();
        $purchase = Purchase::factory()->create(['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Draft]);
        $item = PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => '10.000', 'unit_price' => '160.0000']);
        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/order")->assertOk();
        $receipt = $this->actingAs($user)->postJson('/api/receipts', ['purchase_id' => $purchase->id, 'received_at' => '2026-09-08T10:00:00+09:00', 'business_date' => '2026-09-08', 'items' => [['purchase_item_id' => $item->id, 'quantity' => '9.500', 'unit_price' => '160.0000', 'inspection_loss_quantity' => '0.500', 'inspection_loss_reason' => 'DAMAGE']]])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/receipts/{$receipt}/confirm")->assertOk();
        $log = AuditLog::query()->where('auditable_type', 'RECEIPT')->where('action', 'CONFIRM')->firstOrFail();
        $line = $log->after_values['items'][0];
        $this->assertSame('9.500', $line['quantity']);
        $this->assertSame('0.500', $line['inspection_loss_quantity']);
        $this->assertSame('DAMAGE', $line['inspection_loss_reason']);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'PURCHASE', 'action' => 'CONFIRM']);
    }

    public function test_failed_transaction_does_not_leave_confirmation_audit_log(): void
    {
        $user = $this->user('BUYER');
        $purchase = Purchase::factory()->create(['status' => PurchaseStatus::Ordered]);
        $item = PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ordered_quantity' => '10.000']);
        $receipt = $this->actingAs($user)->postJson('/api/receipts', ['purchase_id' => $purchase->id, 'received_at' => '2026-09-08T10:00:00+09:00', 'business_date' => '2026-09-08', 'items' => [['purchase_item_id' => $item->id, 'quantity' => '10.001', 'unit_price' => '10.0000']]])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/receipts/{$receipt}/confirm")->assertUnprocessable();
        $this->assertDatabaseHas('receipts', ['id' => $receipt, 'status' => 'DRAFT']);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseMissing('audit_logs', ['auditable_type' => 'RECEIPT', 'auditable_id' => $receipt, 'action' => 'CONFIRM']);
    }

    public function test_filters_pagination_order_and_secrets_are_safe(): void
    {
        $user = $this->user('BUYER');
        $ingredient = Ingredient::factory()->create();
        app(AuditLogService::class)->record('UPDATE', 'INGREDIENT', $ingredient->id, ['standard_cost' => '3.333'], ['standard_cost' => '160.0000']);
        $admin = $this->user('ADMIN');
        $response = $this->actingAs($admin)->getJson('/api/audit-logs?action=UPDATE&auditable_type=INGREDIENT&per_page=1')->assertOk();
        $this->assertSame(1, $response->json('meta.per_page'));
        $this->assertSame('3.333', $response->json('data.0.before_values.standard_cost'));
        $this->assertArrayNotHasKey('password', $response->json('data.0'));
        $this->assertArrayNotHasKey('password_hash', $response->json('data.0'));
    }
}
