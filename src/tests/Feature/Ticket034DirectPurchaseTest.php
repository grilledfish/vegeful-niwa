<?php

namespace Tests\Feature;

use App\Enums\PurchaseSourceType;
use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseFaxDocument;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierIngredientOrderSetting;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket034DirectPurchaseTest extends TestCase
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

    private function payload(Supplier $supplier, Ingredient $ingredient): array
    {
        return [
            'supplier_id' => $supplier->id, 'purchased_at' => '2026-10-03T07:30:00+09:00',
            'business_date' => '2026-10-03', 'reason' => '朝市のお買い得品',
            'items' => [['ingredient_id' => $ingredient->id, 'quantity' => '10.000', 'unit_price' => '4.0000']],
        ];
    }

    public function test_direct_purchase_is_received_and_updates_inventory_and_cost_once(): void
    {
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '1.0000']);
        $user = $this->user();
        $headers = ['Idempotency-Key' => 'direct-buy-1'];

        $response = $this->actingAs($user)->postJson('/api/direct-purchases', $this->payload($supplier, $ingredient), $headers)->assertSuccessful();
        $response->assertJsonPath('data.purchase.source_type', 'DIRECT_PURCHASE')
            ->assertJsonPath('data.purchase.status', 'RECEIVED')
            ->assertJsonPath('data.purchase.direct_purchase_reason', '朝市のお買い得品');
        $this->actingAs($user)->postJson('/api/direct-purchases', $this->payload($supplier, $ingredient), $headers)->assertSuccessful();

        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('receipts', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(PurchaseSourceType::DirectPurchase, Purchase::query()->firstOrFail()->source_type);
        $this->assertSame(PurchaseStatus::Received, Purchase::query()->firstOrFail()->status);
        $this->assertSame('10.000', StockMovement::query()->where('movement_type', StockMovementType::Purchase)->firstOrFail()->quantity);
        $this->assertSame('4.0000', $ingredient->fresh()->moving_avg_cost);
    }

    public function test_direct_purchase_requires_reason_and_active_master_data(): void
    {
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create();
        $payload = $this->payload($supplier, $ingredient);
        unset($payload['reason']);

        $this->actingAs($this->user())->postJson('/api/direct-purchases', $payload, ['Idempotency-Key' => 'missing-reason'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->assertDatabaseCount('purchases', 0);
        $this->assertDatabaseCount('receipts', 0);
    }

    public function test_procurement_dashboard_separates_fax_and_direct_purchase(): void
    {
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create();
        $this->actingAs($this->user())->postJson('/api/direct-purchases', $this->payload($supplier, $ingredient), ['Idempotency-Key' => 'direct-analysis'])->assertSuccessful();
        Purchase::factory()->create(['source_type' => PurchaseSourceType::FaxOrder, 'status' => PurchaseStatus::Ordered, 'purchase_date' => '2026-10-03', 'total_amount' => '20.00']);

        $response = $this->actingAs($this->user('OWNER'))->getJson('/api/procurement-dashboard?from=2026-10-01&to=2026-10-31')->assertOk();
        $rows = collect($response->json('data.sources'))->keyBy('source_type');
        $this->assertSame(1, $rows['DIRECT_PURCHASE']['count']);
        $this->assertSame('40.00', $rows['DIRECT_PURCHASE']['amount']);
        $this->assertSame(1, $rows['FAX_ORDER']['count']);
        $this->assertSame('20.00', $rows['FAX_ORDER']['amount']);
    }

    public function test_user_role_cannot_record_or_view_procurement(): void
    {
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create();
        $user = $this->user('USER');

        $this->actingAs($user)->postJson('/api/direct-purchases', $this->payload($supplier, $ingredient), ['Idempotency-Key' => 'user-forbidden'])->assertForbidden();
        $this->actingAs($user)->getJson('/api/procurement-dashboard')->assertForbidden();
    }

    public function test_procurement_dashboard_reports_pending_unsent_overdue_and_unaccounted_alerts(): void
    {
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create();
        $setting = SupplierIngredientOrderSetting::query()->create([
            'supplier_id' => $supplier->id, 'ingredient_id' => $ingredient->id, 'order_unit_type' => 'EACH',
            'units_per_case' => null, 'minimum_order_quantity' => '1.000', 'order_quantity_increment' => '1.000',
            'default_coverage_days' => '1.500', 'active' => true,
        ]);
        $user = $this->user();
        $this->actingAs($user)->postJson('/api/order-recommendations', [
            'business_date' => now('Asia/Tokyo')->addDay()->toDateString(), 'observed_at' => now('Asia/Tokyo')->toISOString(),
            'weather_code' => 'CLEAR', 'items' => [['order_setting_id' => $setting->id, 'observed_stock_quantity' => '0.000', 'daily_forecast_quantity' => '1.000']],
        ])->assertCreated();
        $overdue = Purchase::factory()->create(['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Ordered, 'expected_date' => now('Asia/Tokyo')->subDay()->toDateString()]);
        PurchaseFaxDocument::query()->create(['purchase_id' => $overdue->id, 'status' => 'GENERATED', 'fax_number' => '0412345678', 'document_snapshot' => [], 'output_count' => 1]);
        Purchase::factory()->create(['supplier_id' => $supplier->id, 'source_type' => PurchaseSourceType::DirectPurchase, 'status' => PurchaseStatus::Ordered, 'purchased_at' => now(), 'direct_purchase_reason' => '未計上テスト']);

        $alerts = collect($this->actingAs($user)->getJson('/api/procurement-dashboard')->assertOk()->json('data.alerts'))->pluck('type');
        $this->assertTrue($alerts->contains('RECOMMENDATION_PENDING_APPROVAL'));
        $this->assertTrue($alerts->contains('FAX_NOT_SENT'));
        $this->assertTrue($alerts->contains('PURCHASE_OVERDUE'));
        $this->assertTrue($alerts->contains('DIRECT_PURCHASE_NOT_ACCOUNTED'));
    }
}
