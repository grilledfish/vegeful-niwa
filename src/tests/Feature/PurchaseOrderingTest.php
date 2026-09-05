<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ReorderSuggestionService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseOrderingTest extends TestCase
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

    private function draftPurchase(array $attributes = []): Purchase
    {
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '42.0000']);
        $purchase = Purchase::factory()->create(['supplier_id' => $supplier->id, ...$attributes]);
        PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => '10.000', 'unit_price' => '12.5000', 'amount' => '125.00']);

        return $purchase->load('items');
    }

    public function test_draft_can_be_formally_ordered_and_open_quantity_is_updated(): void
    {
        $purchase = $this->draftPurchase();
        $user = $this->user();

        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/order")->assertOk()
            ->assertJsonPath('data.status', 'ORDERED')
            ->assertJsonPath('data.confirmed_by', $user->id)
            ->assertJsonPath('data.ordered_at', fn ($value): bool => is_string($value));

        $this->assertSame(PurchaseStatus::Ordered, $purchase->fresh()->status);
        $this->assertSame('10.000', app(ReorderSuggestionService::class)->getSuggestions(['limit' => 100000])[0]['open_purchase_quantity']);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_existing_confirm_endpoint_orders_without_inventory_or_receipt_side_effects(): void
    {
        $purchase = $this->draftPurchase();
        $ingredient = $purchase->items->first()->ingredient;
        $movingAverage = $ingredient->moving_avg_cost;

        $this->actingAs($this->user())->postJson("/api/purchases/{$purchase->id}/confirm")->assertOk();

        $this->assertDatabaseCount('receipts', 0);
        $this->assertSame($movingAverage, $ingredient->fresh()->moving_avg_cost);
    }

    public function test_draft_is_excluded_and_ordered_is_included_in_open_quantity(): void
    {
        $purchase = $this->draftPurchase();
        $ingredientId = $purchase->items->first()->ingredient_id;
        $service = app(ReorderSuggestionService::class);

        $this->assertSame('0.000', $service->getSuggestions(['limit' => 100000])[0]['open_purchase_quantity']);
        $this->actingAs($this->user())->postJson("/api/purchases/{$purchase->id}/confirm")->assertOk();
        $row = collect($service->getSuggestions(['limit' => 100000]))->firstWhere('ingredient_id', $ingredientId);
        $this->assertSame('10.000', $row['open_purchase_quantity']);
        $this->assertSame('10.000', $row['available_stock']);
    }

    public function test_ordered_purchase_cannot_be_ordered_or_updated_again(): void
    {
        $purchase = $this->draftPurchase();
        $user = $this->user();
        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/order")->assertOk();
        $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/order")->assertConflict();
        $this->actingAs($user)->putJson("/api/purchases/{$purchase->id}", [
            'supplier_id' => $purchase->supplier_id,
            'purchase_date' => '2026-09-06',
            'items' => [['ingredient_id' => $purchase->items->first()->ingredient_id, 'quantity' => '99.000', 'unit_price' => '1.0000']],
        ])->assertConflict();
    }

    public function test_ordering_requires_at_least_one_item_and_rolls_back_timestamp(): void
    {
        $purchase = Purchase::factory()->create();
        $this->actingAs($this->user())->postJson("/api/purchases/{$purchase->id}/order")->assertConflict();
        $purchase->refresh();
        $this->assertSame(PurchaseStatus::Draft, $purchase->status);
        $this->assertNull($purchase->ordered_at);
        $this->assertNull($purchase->confirmed_at);
    }

    public function test_ordering_accepts_quantity_above_recommendation(): void
    {
        $purchase = $this->draftPurchase();
        $purchase->items->first()->update(['ordered_quantity' => '999.000', 'amount' => '12487.50']);

        $this->actingAs($this->user())->postJson("/api/purchases/{$purchase->id}/order")->assertOk();
        $this->assertSame(PurchaseStatus::Ordered, $purchase->fresh()->status);
    }

    public function test_only_ordering_roles_can_formally_order(): void
    {
        $purchase = $this->draftPurchase();
        $this->actingAs($this->user('INPUT'))->postJson("/api/purchases/{$purchase->id}/order")->assertForbidden();
        $this->actingAs($this->user('REVIEWER'))->postJson("/api/purchases/{$purchase->id}/order")->assertForbidden();
        $this->actingAs($this->user('BUYER'))->postJson("/api/purchases/{$purchase->id}/order")->assertOk();
    }

    public function test_ordered_at_is_returned_and_no_sale_or_purchase_movement_is_created(): void
    {
        $purchase = $this->draftPurchase();
        $this->actingAs($this->user())->postJson("/api/purchases/{$purchase->id}/confirm")->assertJsonPath('data.ordered_at', fn ($value): bool => is_string($value));
        $this->assertSame(0, StockMovement::query()->where('movement_type', StockMovementType::Purchase)->count());
    }

    public function test_ticket014_draft_can_be_formally_ordered(): void
    {
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create(['safety_stock' => '10.000']);
        $source = Purchase::factory()->create(['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Ordered]);
        PurchaseItem::factory()->create(['purchase_id' => $source->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => '1.000', 'received_quantity' => '0.000']);
        $user = $this->user();

        $draftResponse = $this->actingAs($user)->postJson('/api/reorder-suggestions/create-purchases', ['items' => [['ingredient_id' => $ingredient->id, 'quantity' => '9.000']]])->assertOk();
        $draftId = $draftResponse->json('data.purchases.0.id');
        $this->actingAs($user)->postJson("/api/purchases/{$draftId}/order")->assertOk()->assertJsonPath('data.status', 'ORDERED');
        $this->assertSame(PurchaseStatus::Ordered, Purchase::query()->findOrFail($draftId)->status);
    }
}
