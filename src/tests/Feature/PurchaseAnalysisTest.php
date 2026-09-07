<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\ReceiptStatus;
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

class PurchaseAnalysisTest extends TestCase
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

    private function confirmed(User $user, string $ordered, string $received, string $loss, string $cost, string $date, string $reason = 'DAMAGE', ?Supplier $supplier = null, ?Ingredient $ingredient = null): array
    {
        $ingredient ??= Ingredient::factory()->create(['base_unit' => 'kg']);
        $supplier ??= Supplier::factory()->create();
        $purchase = Purchase::factory()->create(['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Ordered]);
        $item = PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => $ordered, 'unit_price' => $cost, 'amount' => '1000.00']);
        $id = $this->actingAs($user)->postJson('/api/receipts', [
            'purchase_id' => $purchase->id, 'received_at' => $date.'T10:00:00+09:00', 'business_date' => $date,
            'items' => [['purchase_item_id' => $item->id, 'quantity' => $received, 'unit_price' => $cost, 'inspection_loss_quantity' => $loss, 'inspection_loss_reason' => $reason]],
        ])->assertCreated()->json('data.id');
        $receipt = Receipt::findOrFail($id);
        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/confirm")->assertOk();

        return [$purchase, $item, $receipt, $ingredient, $supplier];
    }

    public function test_unauthenticated_and_unauthorized_users_are_rejected(): void
    {
        $this->getJson('/api/purchase-analysis')->assertUnauthorized();
        $this->actingAs($this->user('INPUT'))->getJson('/api/purchase-analysis')->assertForbidden();
    }

    public function test_confirmed_receipts_are_aggregated_and_drafts_are_ignored(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['ingredient_code' => 'TOMATO', 'name' => 'トマト', 'base_unit' => 'kg']);
        [$purchase, $item, $receipt, $ingredient, $supplier] = $this->confirmed($user, '100.000', '95.000', '5.000', '200.0000', '2026-09-05', 'SPOILAGE', null, $ingredient);
        $draft = Receipt::factory()->create(['purchase_id' => $purchase->id, 'business_date' => '2026-09-05', 'status' => ReceiptStatus::Draft]);
        $draft->items()->create(['purchase_item_id' => $item->id, 'ingredient_id' => $ingredient->id, 'quantity' => '0.000', 'unit' => 'kg', 'unit_cost' => '200.0000', 'inspection_loss_quantity' => '5.000', 'inspection_loss_reason' => 'DAMAGE']);

        $response = $this->actingAs($user)->getJson('/api/purchase-analysis?from=2026-09-01&to=2026-09-30')->assertOk();
        $row = collect($response->json('data.ingredients'))->firstWhere('ingredient_id', $ingredient->id);
        $this->assertSame('95.000', $row['received_quantity']);
        $this->assertSame('5.000', $row['inspection_loss_quantity']);
        $this->assertSame('5.00', $row['inspection_loss_rate']);
        $this->assertSame('19000.00', $row['purchase_amount']);
        $this->assertSame('1000.00', $row['inspection_loss_estimated_amount']);
        $this->assertSame(1, $response->json('data.summary.receipt_count'));
        $this->assertSame('1000.00', $response->json('data.loss_reasons.0.inspection_loss_estimated_amount'));
    }

    public function test_zero_received_full_loss_has_zero_stock_value_and_zero_division_safe_rate(): void
    {
        $user = $this->user();
        [$purchase, $item, $receipt, $ingredient] = $this->confirmed($user, '10.000', '0.000', '10.000', '160.0000', '2026-09-05', 'DAMAGE');
        $response = $this->actingAs($user)->getJson('/api/purchase-analysis?from=2026-09-05&to=2026-09-05')->assertOk();
        $row = $response->json('data.ingredients.0');
        $this->assertSame('0.000', $row['received_quantity']);
        $this->assertSame('10.000', $row['inspection_loss_quantity']);
        $this->assertSame('100.00', $row['inspection_loss_rate']);
        $this->assertSame('1600.00', $row['inspection_loss_estimated_amount']);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_supplier_and_reason_aggregations_use_amounts_and_period_boundaries(): void
    {
        $user = $this->user();
        $supplier = Supplier::factory()->create(['supplier_code' => 'SUP-A', 'name' => '市場A']);
        $this->confirmed($user, '10.000', '9.000', '1.000', '100.0000', '2026-09-05', 'DAMAGE', $supplier);
        $this->confirmed($user, '20.000', '18.000', '2.000', '50.0000', '2026-09-05', 'SPOILAGE', $supplier, Ingredient::factory()->create(['base_unit' => '本']));
        $this->confirmed($user, '10.000', '0.000', '10.000', '999.0000', '2026-09-04', 'OTHER', $supplier);

        $response = $this->actingAs($user)->getJson('/api/purchase-analysis?from=2026-09-05&to=2026-09-05')->assertOk();
        $this->assertCount(2, $response->json('data.ingredients'));
        $this->assertSame(2, $response->json('data.suppliers.0.receipt_count'));
        $this->assertSame('1800.00', $response->json('data.suppliers.0.purchase_amount'));
        $this->assertSame('200.00', $response->json('data.suppliers.0.inspection_loss_estimated_amount'));
        $this->assertCount(2, $response->json('data.loss_reasons'));
        $this->assertArrayNotHasKey('total_quantity', $response->json('data.summary'));
    }

    public function test_decimal_amount_and_loss_ranking_are_exact_and_ordered(): void
    {
        $user = $this->user();
        $low = Ingredient::factory()->create(['name' => '低ロス']);
        $high = Ingredient::factory()->create(['name' => '高ロス']);
        $this->confirmed($user, '3.333', '3.333', '0.000', '160.0000', '2026-09-05', 'DAMAGE', null, $low);
        $this->confirmed($user, '10.000', '5.000', '5.000', '200.0000', '2026-09-05', 'WEIGHT_DIFFERENCE', null, $high);

        $response = $this->actingAs($user)->getJson('/api/purchase-analysis?from=2026-09-05&to=2026-09-05')->assertOk();
        $this->assertSame('533.28', collect($response->json('data.ingredients'))->firstWhere('ingredient_id', $low->id)['purchase_amount']);
        $this->assertSame($high->id, $response->json('data.top_ingredients.0.ingredient_id'));
        $this->assertSame('1000.00', $response->json('data.summary.inspection_loss_estimated_amount'));
    }
}
