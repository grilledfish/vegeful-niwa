<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReorderPurchaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $now = CarbonImmutable::parse('2026-09-05 12:00:00', 'Asia/Tokyo');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'BUYER'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function suggestionIngredient(Supplier $supplier, string $name = 'バナナ'): Ingredient
    {
        $ingredient = Ingredient::factory()->create(['name' => $name, 'safety_stock' => '10.000', 'moving_avg_cost' => '100.0000']);
        $purchase = Purchase::factory()->create(['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Ordered]);
        PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => '1.000', 'received_quantity' => '0.000', 'unit_price' => '120.0000', 'amount' => '120.00']);

        return $ingredient;
    }

    public function test_one_selected_suggestion_creates_a_draft_purchase_and_item_with_overrides(): void
    {
        $user = $this->user();
        $supplier = Supplier::factory()->create(['name' => '青森仕入先']);
        $ingredient = $this->suggestionIngredient($supplier);
        $beforeMovements = StockMovement::query()->count();

        $response = $this->actingAs($user)->postJson('/api/reorder-suggestions/create-purchases', [
            'items' => [['ingredient_id' => $ingredient->id, 'quantity' => '5.000', 'unit_price' => '150.0000', 'supplier_id' => 999999]],
        ])->assertOk();

        $purchaseId = $response->json('data.purchases.0.id');
        $purchase = Purchase::query()->with('items')->findOrFail($purchaseId);
        $this->assertSame('DRAFT', $purchase->status->value);
        $this->assertSame($supplier->id, $purchase->supplier_id);
        $this->assertSame('5.000', $purchase->items->first()->ordered_quantity);
        $this->assertSame('150.0000', $purchase->items->first()->unit_price);
        $this->assertSame('750.00', $purchase->total_amount);
        $this->assertSame($beforeMovements, StockMovement::query()->count());
    }

    public function test_same_supplier_is_grouped_and_different_suppliers_create_separate_purchases(): void
    {
        $user = $this->user();
        $firstSupplier = Supplier::factory()->create();
        $secondSupplier = Supplier::factory()->create();
        $first = $this->suggestionIngredient($firstSupplier, 'りんご');
        $second = $this->suggestionIngredient($firstSupplier, 'みかん');
        $third = $this->suggestionIngredient($secondSupplier, 'ほうれん草');

        $response = $this->actingAs($user)->postJson('/api/reorder-suggestions/create-purchases', [
            'items' => [
                ['ingredient_id' => $first->id, 'quantity' => '2.000'],
                ['ingredient_id' => $second->id, 'quantity' => '3.000'],
                ['ingredient_id' => $third->id, 'quantity' => '4.000'],
            ],
        ])->assertOk()->assertJsonPath('data.created_purchase_count', 2);

        $this->assertSame(2, Purchase::query()->where('status', PurchaseStatus::Draft)->count());
        $this->assertSame([1, 2], collect($response->json('data.purchases'))->map(fn (array $purchase): int => count($purchase['items']))->sort()->values()->all());
    }

    public function test_supplier_missing_is_rejected_and_no_purchase_is_created(): void
    {
        $user = $this->user();
        $supplier = Supplier::factory()->create();
        $valid = $this->suggestionIngredient($supplier, '設定済み');
        $missing = Ingredient::factory()->create(['name' => '仕入先なし', 'safety_stock' => '10.000']);
        $before = Purchase::query()->count();

        $this->actingAs($user)->postJson('/api/reorder-suggestions/create-purchases', ['items' => [
            ['ingredient_id' => $valid->id, 'quantity' => '2.000'],
            ['ingredient_id' => $missing->id, 'quantity' => '2.000'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame($before, Purchase::query()->count());
    }

    public function test_duplicate_zero_and_unknown_items_are_rejected(): void
    {
        $user = $this->user();
        $supplier = Supplier::factory()->create();
        $ingredient = $this->suggestionIngredient($supplier);
        $this->actingAs($user)->postJson('/api/reorder-suggestions/create-purchases', ['items' => [
            ['ingredient_id' => $ingredient->id, 'quantity' => '1.000'], ['ingredient_id' => $ingredient->id, 'quantity' => '2.000'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('items.0.ingredient_id');
        $this->actingAs($user)->postJson('/api/reorder-suggestions/create-purchases', ['items' => [['ingredient_id' => $ingredient->id, 'quantity' => '0.000']]])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
        $this->actingAs($user)->postJson('/api/reorder-suggestions/create-purchases', ['items' => [['ingredient_id' => 999999, 'quantity' => '1.000']]])->assertUnprocessable()->assertJsonValidationErrors('items.0.ingredient_id');
    }

    public function test_creation_recalculates_latest_suggestion_and_rejects_when_now_unnecessary(): void
    {
        $user = $this->user();
        $supplier = Supplier::factory()->create();
        $ingredient = $this->suggestionIngredient($supplier);
        $before = Purchase::query()->count();
        PurchaseItem::factory()->create(['purchase_id' => Purchase::factory()->create(['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Ordered])->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => '20.000', 'received_quantity' => '0.000']);

        $this->actingAs($user)->postJson('/api/reorder-suggestions/create-purchases', ['items' => [['ingredient_id' => $ingredient->id, 'quantity' => '5.000']]])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame($before + 1, Purchase::query()->count());
    }

    public function test_read_only_roles_cannot_create_and_user_cannot_view_or_create(): void
    {
        $supplier = Supplier::factory()->create();
        $ingredient = $this->suggestionIngredient($supplier);
        $this->actingAs($this->user('REVIEWER'))->postJson('/api/reorder-suggestions/create-purchases', ['items' => [['ingredient_id' => $ingredient->id, 'quantity' => '1.000']]])->assertForbidden();
        $this->actingAs($this->user('USER'))->getJson('/api/reorder-suggestions/summary')->assertForbidden();
        $this->actingAs($this->user('USER'))->postJson('/api/reorder-suggestions/create-purchases', ['items' => [['ingredient_id' => $ingredient->id, 'quantity' => '1.000']]])->assertForbidden();
    }

    public function test_mixed_invalid_selection_does_not_leave_partial_draft_purchase(): void
    {
        $user = $this->user();
        $supplier = Supplier::factory()->create();
        $valid = $this->suggestionIngredient($supplier, '有効材料');
        $invalid = Ingredient::factory()->create(['name' => '無効材料', 'safety_stock' => '10.000']);
        $beforeDrafts = Purchase::query()->where('status', PurchaseStatus::Draft)->count();

        $this->actingAs($user)->postJson('/api/reorder-suggestions/create-purchases', ['items' => [
            ['ingredient_id' => $valid->id, 'quantity' => '2.000'], ['ingredient_id' => $invalid->id, 'quantity' => '2.000'],
        ]])->assertUnprocessable();
        $this->assertSame($beforeDrafts, Purchase::query()->where('status', PurchaseStatus::Draft)->count());
    }
}
