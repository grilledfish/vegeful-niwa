<?php

namespace Tests\Feature;

use App\Enums\CustomerOrderStatus;
use App\Enums\RecipeVersionStatus;
use App\Enums\StockMovementType;
use App\Models\CustomerOrder;
use App\Models\Ingredient;
use App\Models\Payment;
use App\Models\PickupSlot;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket037FulfillmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_paid_order_becomes_one_confirmed_sale_and_moves_stock_once(): void
    {
        [$order, $operator] = $this->paidOrder();
        $headers = ['Idempotency-Key' => 'accept-order'];

        $response = $this->actingAs($operator)->postJson("/api/customer-orders/{$order->id}/accept", [], $headers)->assertOk();
        $response->assertJsonPath('data.status', 'ACCEPTED')->assertJsonPath('data.version', 2);
        $this->actingAs($operator)->postJson("/api/customer-orders/{$order->id}/accept", [], $headers)->assertOk()->assertHeader('Idempotency-Replayed', 'true');

        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_items', 1);
        $this->assertDatabaseCount('sale_item_costs', 1);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'SALE', 'quantity' => '-10']);
        $this->assertNotNull($order->fresh()->sale_id);
    }

    public function test_fulfillment_requires_payment_role_sequence_and_current_version(): void
    {
        [$order, $operator, $customer] = $this->paidOrder();
        $this->actingAs($customer)->postJson("/api/customer-orders/{$order->id}/accept", [], ['Idempotency-Key' => 'customer-accept'])->assertForbidden();
        $order->update(['status' => CustomerOrderStatus::PaymentPending]);
        $this->actingAs($operator)->postJson("/api/customer-orders/{$order->id}/accept", [], ['Idempotency-Key' => 'unpaid'])->assertUnprocessable();
        $order->update(['status' => CustomerOrderStatus::Paid]);
        $this->actingAs($operator)->postJson("/api/customer-orders/{$order->id}/accept", [], ['Idempotency-Key' => 'accept'])->assertOk();

        $this->actingAs($operator)->postJson("/api/customer-orders/{$order->id}/status", ['status' => 'READY', 'version' => 2], ['Idempotency-Key' => 'skip'])->assertUnprocessable();
        $this->actingAs($operator)->postJson("/api/customer-orders/{$order->id}/status", ['status' => 'PREPARING', 'version' => 1], ['Idempotency-Key' => 'stale'])->assertConflict();
        foreach ([['PREPARING', 2], ['READY', 3], ['COMPLETED', 4]] as [$status, $version]) {
            $this->actingAs($operator)->postJson("/api/customer-orders/{$order->id}/status", ['status' => $status, 'version' => $version], ['Idempotency-Key' => "state-$status"])->assertOk()->assertJsonPath('data.status', $status);
        }
        $this->assertSame(CustomerOrderStatus::Completed, $order->fresh()->status);
    }

    public function test_cancellation_refunds_reverses_sale_and_releases_slot_once(): void
    {
        [$order, $operator] = $this->paidOrder();
        $this->actingAs($operator)->postJson("/api/customer-orders/{$order->id}/accept", [], ['Idempotency-Key' => 'accept-refund'])->assertOk();
        $payload = ['reason' => '顧客都合', 'version' => 2];
        $headers = ['Idempotency-Key' => 'refund-order'];
        $this->actingAs($operator)->postJson("/api/customer-orders/{$order->id}/cancel", $payload, $headers)->assertOk()->assertJsonPath('data.status', 'REFUNDED');
        $this->actingAs($operator)->postJson("/api/customer-orders/{$order->id}/cancel", $payload, $headers)->assertOk()->assertHeader('Idempotency-Replayed', 'true');
        $this->assertDatabaseCount('refunds', 1);
        $this->assertDatabaseHas('payments', ['customer_order_id' => $order->id, 'status' => 'REFUNDED']);
        $this->assertDatabaseHas('sales', ['id' => $order->fresh()->sale_id, 'status' => 'CANCELLED']);
        $this->assertSame(0, $order->pickupSlot->fresh()->reserved_count);
        $this->assertDatabaseCount('stock_movements', 3);
    }

    private function paidOrder(): array
    {
        $customer = $this->user('USER');
        $operator = $this->user('OWNER');
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '2.0000']);
        $recipe = Recipe::factory()->create(['created_by' => $operator]);
        $version = RecipeVersion::factory()->create(['recipe_id' => $recipe, 'status' => RecipeVersionStatus::Active, 'created_by' => $operator]);
        RecipeVersionItem::query()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => '10.000']);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id, 'selling_price' => '648.00']);
        StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::OtherIn, 'quantity' => '100.000', 'unit_cost' => '2.0000', 'reference_type' => 'TEST', 'reference_id' => 1, 'occurred_at' => now(), 'business_date' => now()->toDateString(), 'created_by' => $operator->id, 'created_at' => now()]);
        $store = Store::query()->create(['code' => 'MAIN', 'name' => '本店', 'active' => true]);
        $slot = PickupSlot::query()->create(['store_id' => $store->id, 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2), 'capacity' => 5, 'reserved_count' => 1, 'active' => true]);
        $order = CustomerOrder::query()->create(['order_no' => fake()->unique()->bothify('CO-########'), 'user_id' => $customer->id, 'store_id' => $store->id, 'pickup_slot_id' => $slot->id, 'status' => CustomerOrderStatus::Paid, 'pickup_at' => $slot->starts_at, 'payment_expires_at' => now()->addMinutes(15), 'subtotal' => '600.00', 'tax_amount' => '48.00', 'total_amount' => '648.00', 'version' => 1]);
        $order->items()->create(['product_id' => $product->id, 'recipe_version_id' => $version->id, 'quantity' => '1.000', 'unit_price' => '648.00', 'amount' => '648.00', 'cost_amount' => '20.00', 'gross_profit' => '628.00', 'tax_rate' => '0.0800', 'product_snapshot_json' => [], 'recipe_snapshot_json' => [], 'material_snapshot_json' => [], 'allergen_snapshot_json' => []]);
        Payment::query()->create(['customer_order_id' => $order->id, 'provider' => 'MOCK', 'provider_payment_id' => fake()->uuid(), 'status' => 'CAPTURED', 'currency' => 'JPY', 'amount' => '648.00', 'captured_at' => now()]);

        return [$order, $operator, $customer];
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }
}
