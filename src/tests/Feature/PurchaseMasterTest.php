<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PurchaseMasterTest extends TestCase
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

    private function payload(?Supplier $supplier = null, ?array $items = null): array
    {
        $supplier ??= Supplier::factory()->create();
        $items ??= [['ingredient_id' => Ingredient::factory()->create()->id, 'quantity' => '10.125', 'unit_price' => '12.3456']];

        return ['supplier_id' => $supplier->id, 'purchase_date' => '2026-09-04', 'expected_date' => '2026-09-06', 'remarks' => '午前納品', 'items' => $items];
    }

    private function purchaseWithItem(array $attributes = []): Purchase
    {
        $purchase = Purchase::factory()->create($attributes);
        PurchaseItem::factory()->create(['purchase_id' => $purchase->id]);

        return $purchase;
    }

    public function test_purchase_with_multiple_items_can_be_created_and_amounts_are_exact_strings(): void
    {
        $items = [
            ['ingredient_id' => Ingredient::factory()->create()->id, 'quantity' => '2.500', 'unit_price' => '10.0000'],
            ['ingredient_id' => Ingredient::factory()->create()->id, 'quantity' => '3.000', 'unit_price' => '2.3450'],
        ];
        $response = $this->actingAs($this->user('BUYER'))->postJson('/api/purchases', $this->payload(items: $items));
        $response->assertCreated()->assertJsonPath('data.status', 'DRAFT')->assertJsonPath('data.total_amount', '32.04')->assertJsonCount(2, 'data.items')->assertJsonPath('data.items.1.line_amount', '7.04');
        $this->assertMatchesRegularExpression('/^PO-\d{8}-[A-F0-9]{8}$/', $response->json('data.purchase_no'));
    }

    public function test_only_active_supplier_can_be_selected(): void
    {
        $supplier = Supplier::factory()->create(['active' => false]);
        $this->actingAs($this->user())->postJson('/api/purchases', $this->payload($supplier))->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
    }

    public function test_only_active_ingredients_can_be_selected(): void
    {
        $ingredient = Ingredient::factory()->create(['active' => false]);
        $this->actingAs($this->user())->postJson('/api/purchases', $this->payload(items: [['ingredient_id' => $ingredient->id, 'quantity' => '1.000', 'unit_price' => '1.0000']]))->assertUnprocessable()->assertJsonValidationErrors('items.0.ingredient_id');
    }

    #[DataProvider('invalidNumbers')]
    public function test_invalid_item_numbers_are_rejected(string $field, string $value): void
    {
        $item = ['ingredient_id' => Ingredient::factory()->create()->id, 'quantity' => '1.000', 'unit_price' => '1.0000'];
        $item[$field] = $value;
        $this->actingAs($this->user())->postJson('/api/purchases', $this->payload(items: [$item]))->assertUnprocessable()->assertJsonValidationErrors("items.0.{$field}");
    }

    public static function invalidNumbers(): array
    {
        return [['quantity', '0'], ['quantity', '-0.001'], ['unit_price', '-0.0001']];
    }

    public function test_draft_can_be_updated_and_items_replaced(): void
    {
        $purchase = $this->purchaseWithItem();
        $ingredient = Ingredient::factory()->create();
        $response = $this->actingAs($this->user('INPUT'))->putJson("/api/purchases/{$purchase->id}", $this->payload(items: [['ingredient_id' => $ingredient->id, 'quantity' => '5.000', 'unit_price' => '3.0000']]));
        $response->assertOk()->assertJsonPath('data.total_amount', '15.00')->assertJsonCount(1, 'data.items');
        $this->assertDatabaseCount('purchase_items', 1);
    }

    public function test_ordered_purchase_cannot_be_updated(): void
    {
        $purchase = $this->purchaseWithItem(['status' => PurchaseStatus::Ordered]);
        $this->actingAs($this->user())->putJson("/api/purchases/{$purchase->id}", $this->payload())->assertConflict();
    }

    public function test_purchase_can_be_confirmed_without_inventory_side_effects(): void
    {
        $purchase = $this->purchaseWithItem();
        $user = $this->user('BUYER');
        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/confirm")->assertOk()->assertJsonPath('data.status', 'ORDERED')->assertJsonPath('data.confirmed_by', $user->id);
        $this->assertSame('ORDERED', $purchase->fresh()->status->value);
        $this->assertFalse(SchemaInspector::tableExists('stock_movements'));
    }

    public function test_double_confirmation_is_rejected(): void
    {
        $purchase = $this->purchaseWithItem();
        $user = $this->user();
        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/confirm")->assertOk();
        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/confirm")->assertConflict();
    }

    public function test_draft_and_ordered_purchase_can_be_cancelled(): void
    {
        foreach ([PurchaseStatus::Draft, PurchaseStatus::Ordered] as $status) {
            $purchase = $this->purchaseWithItem(['status' => $status]);
            $this->actingAs($this->user())->postJson("/api/purchases/{$purchase->id}/cancel", ['reason' => '発注不要'])->assertOk()->assertJsonPath('data.status', 'CANCELLED')->assertJsonPath('data.cancellation_reason', '発注不要');
        }
    }

    public function test_double_cancellation_is_rejected(): void
    {
        $purchase = $this->purchaseWithItem();
        $user = $this->user();
        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/cancel")->assertOk();
        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/cancel")->assertConflict();
    }

    public function test_confirmation_rolls_back_when_items_are_missing(): void
    {
        $purchase = Purchase::factory()->create();
        $this->actingAs($this->user())->postJson("/api/purchases/{$purchase->id}/confirm")->assertConflict();
        $purchase->refresh();
        $this->assertSame(PurchaseStatus::Draft, $purchase->status);
        $this->assertNull($purchase->confirmed_by);
        $this->assertNull($purchase->confirmed_at);
    }

    public function test_list_detail_filters_and_inactive_historical_masters_work(): void
    {
        $supplier = Supplier::factory()->create(['supplier_code' => 'OLD-SUP', 'name' => '過去仕入先', 'active' => false]);
        $ingredient = Ingredient::factory()->create(['active' => false]);
        $purchase = Purchase::factory()->create(['supplier_id' => $supplier->id, 'purchase_no' => 'PO-TARGET', 'purchase_date' => '2026-09-04', 'status' => PurchaseStatus::Ordered]);
        PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id]);
        $user = $this->user('REVIEWER');
        $this->actingAs($user)->getJson('/api/purchases?purchase_no=target&supplier=過去&status=ORDERED&purchase_date_from=2026-09-01&purchase_date_to=2026-09-30')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.supplier.active', false);
        $this->actingAs($user)->getJson("/api/purchases/{$purchase->id}")->assertOk()->assertJsonPath('data.items.0.ingredient.active', false);
    }

    public function test_authentication_and_authorization_are_enforced(): void
    {
        $this->getJson('/api/purchases')->assertUnauthorized();
        $this->actingAs($this->user('USER'))->getJson('/api/purchases')->assertForbidden();
        $purchase = $this->purchaseWithItem();
        $this->actingAs($this->user('INPUT'))->postJson("/api/purchases/{$purchase->id}/confirm")->assertForbidden();
    }

    public function test_delete_route_does_not_exist(): void
    {
        $purchase = $this->purchaseWithItem();
        $this->actingAs($this->user())->deleteJson("/api/purchases/{$purchase->id}")->assertMethodNotAllowed();
        $this->assertModelExists($purchase);
    }

    public function test_database_constraints_reject_invalid_status_and_quantity(): void
    {
        $purchase = $this->purchaseWithItem();
        try {
            DB::table('purchases')->where('id', $purchase->id)->update(['status' => 'INVALID']);
            $this->fail('Status check was not enforced.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
        $this->expectException(QueryException::class);
        DB::table('purchase_items')->insert(['purchase_id' => $purchase->id, 'ingredient_id' => Ingredient::factory()->create()->id, 'ordered_quantity' => 0, 'unit_price' => 0, 'amount' => 0, 'received_quantity' => 0]);
    }
}

final class SchemaInspector
{
    public static function tableExists(string $table): bool
    {
        return Schema::hasTable($table);
    }
}
