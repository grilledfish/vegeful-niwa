<?php

namespace Tests\Feature;

use App\Enums\CustomerOrderStatus;
use App\Enums\RecipeVersionStatus;
use App\Enums\StockMovementType;
use App\Models\CustomerOrder;
use App\Models\Ingredient;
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

class Ticket035CustomerOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_customer_creates_idempotent_order_with_fixed_snapshots(): void
    {
        [$user, $slot, $product, $version, $ingredient] = $this->fixture();
        $payload = $this->payload($slot, $product, $version);
        $headers = ['Idempotency-Key' => 'customer-order-1'];

        $response = $this->actingAs($user)->postJson('/api/customer-orders', $payload, $headers)->assertCreated();
        $response->assertJsonPath('data.status', 'PAYMENT_PENDING')
            ->assertJsonPath('data.total_amount', '1296.00')
            ->assertJsonPath('data.subtotal', '1200.00')
            ->assertJsonPath('data.tax_amount', '96.00')
            ->assertJsonPath('data.items.0.cost_amount', '30.00')
            ->assertJsonPath('data.items.0.material_snapshot.0.quantity', '30.000');
        $this->actingAs($user)->postJson('/api/customer-orders', $payload, $headers)->assertCreated()->assertHeader('Idempotency-Replayed', 'true');

        $this->assertDatabaseCount('customer_orders', 1);
        $this->assertDatabaseCount('customer_order_items', 1);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertSame(1, $slot->fresh()->reserved_count);
        $this->assertDatabaseCount('stock_movements', 1);

        $product->update(['name' => '変更後', 'selling_price' => '999.00']);
        $ingredient->update(['name' => '変更後材料', 'moving_avg_cost' => '9.0000']);
        $order = CustomerOrder::query()->with('items')->firstOrFail();
        $this->assertSame('スムージー', $order->items[0]->product_snapshot_json['name']);
        $this->assertSame('バナナ', $order->items[0]->material_snapshot_json[0]['name']);
        $this->assertSame('1296.00', $order->total_amount);
    }

    public function test_capacity_and_invalid_data_are_rejected_but_stock_is_checked_at_acceptance(): void
    {
        [$user, $slot, $product, $version, $ingredient] = $this->fixture();
        $slot->update(['reserved_count' => 1]);
        $this->actingAs($user)->postJson('/api/customer-orders', $this->payload($slot, $product, $version), ['Idempotency-Key' => 'full'])->assertUnprocessable();

        $slot->update(['reserved_count' => 0]);
        StockMovement::query()->delete();
        $response = $this->actingAs($user)->postJson('/api/customer-orders', $this->payload($slot, $product, $version), ['Idempotency-Key' => 'no-stock'])->assertCreated();
        $order = CustomerOrder::query()->findOrFail($response->json('data.id'));
        $order->update(['status' => CustomerOrderStatus::Paid]);
        $owner = $this->user('OWNER');
        $this->actingAs($owner)->postJson("/api/customer-orders/{$order->id}/accept", [], ['Idempotency-Key' => 'no-stock-accept'])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertDatabaseCount('sales', 0);

        $order->delete();
        $slot->update(['reserved_count' => 0]);
        $ingredient->update(['active' => false]);
        $this->actingAs($user)->postJson('/api/customer-orders', $this->payload($slot, $product, $version), ['Idempotency-Key' => 'inactive'])->assertUnprocessable();
    }

    public function test_customer_cannot_view_another_customers_order_but_owner_can(): void
    {
        [$user, $slot, $product, $version] = $this->fixture();
        $orderId = $this->actingAs($user)->postJson('/api/customer-orders', $this->payload($slot, $product, $version), ['Idempotency-Key' => 'private'])->json('data.id');

        $other = $this->user();
        $this->actingAs($other)->getJson("/api/customer-orders/$orderId")->assertForbidden();
        $this->actingAs($other)->getJson('/api/customer-orders')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->user('OWNER'))->getJson("/api/customer-orders/$orderId")->assertOk();
    }

    private function fixture(): array
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['name' => 'バナナ', 'moving_avg_cost' => '1.0000']);
        $recipe = Recipe::factory()->create(['name' => 'バナナレシピ', 'created_by' => $user]);
        $version = RecipeVersion::factory()->create(['recipe_id' => $recipe, 'status' => RecipeVersionStatus::Active, 'created_by' => $user]);
        RecipeVersionItem::query()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => '15.000', 'sort_order' => 1]);
        $product = Product::factory()->create(['name' => 'スムージー', 'standard_recipe_id' => $recipe->id, 'selling_price' => '648.00', 'tax_rate' => '0.0800']);
        StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::OtherIn, 'quantity' => '100.000', 'unit_cost' => '1.0000', 'reference_type' => 'TEST', 'reference_id' => 1, 'occurred_at' => now(), 'business_date' => now()->toDateString(), 'reason' => 'test', 'created_by' => $user->id, 'created_at' => now()]);
        $store = Store::query()->create(['code' => 'MAIN', 'name' => '本店', 'active' => true]);
        $slot = PickupSlot::query()->create(['store_id' => $store->id, 'starts_at' => now()->addHour(), 'ends_at' => now()->addMinutes(90), 'capacity' => 1, 'reserved_count' => 0, 'active' => true]);

        return [$user, $slot, $product, $version, $ingredient];
    }

    private function payload(PickupSlot $slot, Product $product, RecipeVersion $version): array
    {
        return ['store_id' => $slot->store_id, 'pickup_slot_id' => $slot->id, 'items' => [['product_id' => $product->id, 'recipe_version_id' => $version->id, 'quantity' => '2.000']]];
    }

    private function user(string $role = 'USER'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }
}
