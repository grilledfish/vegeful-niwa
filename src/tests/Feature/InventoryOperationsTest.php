<?php

namespace Tests\Feature;

use App\Enums\InventoryDocumentStatus;
use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\InventoryCount;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Waste;
use App\Services\InventoryOperationService;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryOperationsTest extends TestCase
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

    private function movement(Ingredient $ingredient, User $user, string $quantity): StockMovement
    {
        return StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::Adjustment, 'quantity' => $quantity, 'unit_cost' => $ingredient->moving_avg_cost, 'reference_type' => 'TEST', 'reference_id' => random_int(1, 999999), 'occurred_at' => now(), 'business_date' => '2026-09-04', 'reason' => 'test', 'created_by' => $user->id]);
    }

    private function countPayload(array $ingredients, array $actual): array
    {
        return ['business_date' => '2026-09-04', 'counted_at' => '2026-09-04T10:00:00+09:00', 'remarks' => '循環棚卸', 'items' => collect($ingredients)->values()->map(fn (Ingredient $ingredient, int $index) => ['ingredient_id' => $ingredient->id, 'actual_quantity' => $actual[$index]])->all()];
    }

    private function createCount(User $user, array $ingredients, array $actual): InventoryCount
    {
        $id = $this->actingAs($user)->postJson('/api/inventory-counts', $this->countPayload($ingredients, $actual))->assertCreated()->json('data.id');

        return InventoryCount::findOrFail($id);
    }

    private function wastePayload(Ingredient $ingredient, string $quantity = '2.500'): array
    {
        return ['ingredient_id' => $ingredient->id, 'quantity' => $quantity, 'reason_code' => 'DAMAGE', 'reason_text' => '傷みを確認', 'business_date' => '2026-09-04', 'wasted_at' => '2026-09-04T11:00:00+09:00', 'remarks' => '写真確認済み'];
    }

    private function createWaste(User $user, Ingredient $ingredient, string $quantity = '2.500'): Waste
    {
        $id = $this->actingAs($user)->postJson('/api/wastes', $this->wastePayload($ingredient, $quantity))->assertCreated()->json('data.id');

        return Waste::findOrFail($id);
    }

    public function test_inventory_count_registers_multiple_ingredients_and_exact_differences(): void
    {
        $user = $this->user('INPUT');
        $first = Ingredient::factory()->create();
        $second = Ingredient::factory()->create();
        $this->movement($first, $user, '10.000');
        $this->movement($second, $user, '4.500');

        $this->actingAs($user)->postJson('/api/inventory-counts', $this->countPayload([$first, $second], ['9.250', '5.000']))
            ->assertCreated()->assertJsonCount(2, 'data.items')->assertJsonPath('data.items.0.theoretical_quantity', '10.000')->assertJsonPath('data.items.0.difference_quantity', '-0.750')->assertJsonPath('data.items.1.difference_quantity', '0.500');
    }

    public function test_inventory_count_rejects_duplicate_ingredient_and_negative_actual(): void
    {
        $ingredient = Ingredient::factory()->create();
        $payload = $this->countPayload([$ingredient, $ingredient], ['1.000', '-1.000']);
        $this->actingAs($this->user('INPUT'))->postJson('/api/inventory-counts', $payload)->assertUnprocessable()->assertJsonValidationErrors(['items.1.ingredient_id', 'items.1.actual_quantity']);
    }

    public function test_count_confirmation_recalculates_stock_and_creates_signed_stocktake_movements(): void
    {
        $user = $this->user('BUYER');
        $low = Ingredient::factory()->create();
        $high = Ingredient::factory()->create();
        $zero = Ingredient::factory()->create();
        foreach ([$low, $high, $zero] as $ingredient) {
            $this->movement($ingredient, $user, '10.000');
        }
        $count = $this->createCount($user, [$low, $high, $zero], ['7.500', '13.000', '10.000']);
        $this->movement($low, $user, '1.000');

        $this->actingAs($user)->postJson("/api/inventory-counts/{$count->id}/confirm")->assertOk()->assertJsonPath('data.status', 'CONFIRMED')->assertJsonPath('data.items.0.theoretical_quantity', '11.000')->assertJsonPath('data.items.0.difference_quantity', '-3.500');
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'STOCKTAKE', 'ingredient_id' => $low->id, 'quantity' => -3.5]);
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'STOCKTAKE', 'ingredient_id' => $high->id, 'quantity' => 3]);
        $this->assertSame(2, StockMovement::query()->where('movement_type', 'STOCKTAKE')->count());
    }

    public function test_count_double_confirmation_is_rejected_and_database_rejects_duplicate_movement(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create();
        $count = $this->createCount($user, [$ingredient], ['2.000']);
        $this->actingAs($user)->postJson("/api/inventory-counts/{$count->id}/confirm")->assertOk();
        $this->actingAs($user)->postJson("/api/inventory-counts/{$count->id}/confirm")->assertConflict();
        $movement = StockMovement::query()->where('movement_type', 'STOCKTAKE')->firstOrFail();
        $this->expectException(QueryException::class);
        StockMovement::query()->create($movement->only(['ingredient_id', 'movement_type', 'quantity', 'unit_cost', 'reference_type', 'reference_id', 'occurred_at', 'business_date', 'reason', 'created_by']));
    }

    public function test_count_confirmation_rolls_back_when_movement_insert_fails(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create();
        $count = $this->createCount($user, [$ingredient], ['2.000']);
        $item = $count->items()->firstOrFail();
        StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::Stocktake, 'quantity' => '1.000', 'unit_cost' => '0.1200', 'reference_type' => 'INVENTORY_COUNT_ITEM', 'reference_id' => $item->id, 'occurred_at' => now(), 'business_date' => '2026-09-04', 'reason' => 'conflict', 'created_by' => $user->id]);
        try {
            app(InventoryOperationService::class)->confirmCount($count, $user);
            $this->fail('Expected duplicate movement failure.');
        } catch (QueryException) {
        }
        $this->assertSame(InventoryDocumentStatus::Draft, $count->fresh()->status);
        $this->assertSame('0.000', $item->fresh()->theoretical_quantity);
        $this->assertSame('2.000', $item->fresh()->difference_quantity);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_draft_count_can_be_updated_and_cancelled_without_delete_route(): void
    {
        $user = $this->user('BUYER');
        $ingredient = Ingredient::factory()->create();
        $count = $this->createCount($user, [$ingredient], ['1.000']);
        $this->actingAs($user)->putJson("/api/inventory-counts/{$count->id}", $this->countPayload([$ingredient], ['2.000']))->assertOk()->assertJsonPath('data.items.0.actual_quantity', '2.000');
        $this->actingAs($user)->postJson("/api/inventory-counts/{$count->id}/cancel", ['reason' => '再計数'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->actingAs($user)->deleteJson("/api/inventory-counts/{$count->id}")->assertMethodNotAllowed();
    }

    public function test_inventory_count_authentication_and_roles_are_enforced(): void
    {
        $ingredient = Ingredient::factory()->create();
        $this->postJson('/api/inventory-counts', $this->countPayload([$ingredient], ['1.000']))->assertUnauthorized();
        $this->actingAs($this->user('USER'))->getJson('/api/inventory-counts')->assertForbidden();
        $this->actingAs($this->user('REVIEWER'))->postJson('/api/inventory-counts', $this->countPayload([$ingredient], ['1.000']))->assertForbidden();
    }

    public function test_waste_registration_and_confirmation_create_negative_movement_and_reduce_stock(): void
    {
        $user = $this->user('BUYER');
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '120.0000']);
        $this->movement($ingredient, $user, '10.000');
        $waste = $this->createWaste($user, $ingredient, '2.500');
        $this->assertSame('300.00', $waste->cost);
        $this->actingAs($user)->postJson("/api/wastes/{$waste->id}/confirm")->assertOk()->assertJsonPath('data.status', 'CONFIRMED');
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'WASTE', 'quantity' => -2.5, 'reference_type' => 'WASTE', 'reference_id' => $waste->id]);
        $this->actingAs($user)->getJson('/api/inventory')->assertOk()->assertJsonPath('data.0.current_stock', '7.500');
    }

    public function test_waste_confirmation_reloads_moving_average_cost_after_draft_creation(): void
    {
        $user = $this->user('BUYER');
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '100.0000']);
        $waste = $this->createWaste($user, $ingredient, '3.333');
        $this->assertSame('100.0000', $waste->unit_cost);
        $ingredient->update(['moving_avg_cost' => '160.0000']);

        $this->actingAs($user)->postJson("/api/wastes/{$waste->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'CONFIRMED')
            ->assertJsonPath('data.unit_cost', '160.0000')
            ->assertJsonPath('data.cost', '533.28');

        $this->assertSame('160.0000', $waste->fresh()->unit_cost);
        $this->assertSame('533.28', $waste->fresh()->cost);
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'WASTE', 'unit_cost' => 160, 'quantity' => -3.333, 'reference_id' => $waste->id]);
    }

    public function test_waste_allows_negative_stock_with_required_reason(): void
    {
        $user = $this->user('BUYER');
        $ingredient = Ingredient::factory()->create();
        $waste = $this->createWaste($user, $ingredient, '2.000');
        $this->actingAs($user)->postJson("/api/wastes/{$waste->id}/confirm")->assertOk();
        $this->assertSame('-2.000', StockMovement::query()->where('movement_type', 'WASTE')->firstOrFail()->quantity);
        $payload = $this->wastePayload($ingredient);
        unset($payload['reason_code']);
        $this->actingAs($user)->postJson('/api/wastes', $payload)->assertUnprocessable()->assertJsonValidationErrors('reason_code');
    }

    public function test_waste_validates_positive_quantity_and_exact_cost(): void
    {
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '1.2345']);
        $user = $this->user('INPUT');
        $this->actingAs($user)->postJson('/api/wastes', $this->wastePayload($ingredient, '0.000'))->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->actingAs($user)->postJson('/api/wastes', $this->wastePayload($ingredient, '3.333'))->assertCreated()->assertJsonPath('data.cost', '4.11')->assertJsonPath('data.unit_cost', '1.2345');
    }

    public function test_waste_double_confirmation_and_confirmed_cancellation_are_rejected(): void
    {
        $user = $this->user('ADMIN');
        $waste = $this->createWaste($user, Ingredient::factory()->create());
        $this->actingAs($user)->postJson("/api/wastes/{$waste->id}/confirm")->assertOk();
        $this->actingAs($user)->postJson("/api/wastes/{$waste->id}/confirm")->assertConflict();
        $this->actingAs($user)->postJson("/api/wastes/{$waste->id}/cancel")->assertConflict();
        $this->assertSame(1, StockMovement::query()->where('movement_type', 'WASTE')->count());
    }

    public function test_waste_confirmation_rolls_back_when_movement_insert_fails(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create();
        $waste = $this->createWaste($user, $ingredient);
        StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::Waste, 'quantity' => '-1.000', 'unit_cost' => '0.1200', 'reference_type' => 'WASTE', 'reference_id' => $waste->id, 'occurred_at' => now(), 'business_date' => '2026-09-04', 'reason' => 'conflict', 'created_by' => $user->id]);

        try {
            app(InventoryOperationService::class)->confirmWaste($waste, $user);
            $this->fail('Expected duplicate movement failure.');
        } catch (QueryException) {
        }

        $this->assertSame(InventoryDocumentStatus::Draft, $waste->fresh()->status);
        $this->assertNull($waste->fresh()->confirmed_at);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_draft_waste_can_be_updated_and_cancelled(): void
    {
        $user = $this->user('INPUT');
        $ingredient = Ingredient::factory()->create();
        $waste = $this->createWaste($user, $ingredient);
        $this->actingAs($user)->putJson("/api/wastes/{$waste->id}", $this->wastePayload($ingredient, '1.250'))->assertOk()->assertJsonPath('data.quantity', '1.250');
        $this->actingAs($this->user('OWNER'))->postJson("/api/wastes/{$waste->id}/cancel")->assertOk()->assertJsonPath('data.status', 'CANCELLED');
    }

    public function test_waste_authentication_and_roles_are_enforced(): void
    {
        $ingredient = Ingredient::factory()->create();
        $this->postJson('/api/wastes', $this->wastePayload($ingredient))->assertUnauthorized();
        $this->actingAs($this->user('USER'))->getJson('/api/wastes')->assertForbidden();
        $this->actingAs($this->user('REVIEWER'))->postJson('/api/wastes', $this->wastePayload($ingredient))->assertForbidden();
    }

    public function test_positive_and_negative_adjustments_create_movements_and_change_inventory(): void
    {
        $user = $this->user('OWNER');
        $ingredient = Ingredient::factory()->create();
        foreach ([['5.000', '初期在庫補正'], ['-1.250', '破損訂正']] as [$quantity, $reason]) {
            $this->actingAs($user)->postJson('/api/inventory-adjustments', ['ingredient_id' => $ingredient->id, 'quantity' => $quantity, 'business_date' => '2026-09-04', 'occurred_at' => '2026-09-04T12:00:00+09:00', 'reason' => $reason])->assertCreated()->assertJsonPath('data.quantity', $quantity);
        }
        $this->assertSame(['5.000', '-1.250'], StockMovement::query()->where('movement_type', 'ADJUSTMENT')->orderBy('id')->pluck('quantity')->all());
        $this->actingAs($user)->getJson('/api/inventory')->assertOk()->assertJsonPath('data.0.current_stock', '3.750');
    }

    public function test_adjustment_rejects_zero_and_requires_reason(): void
    {
        $payload = ['ingredient_id' => Ingredient::factory()->create()->id, 'quantity' => '0.000', 'business_date' => '2026-09-04', 'occurred_at' => now()->toISOString(), 'reason' => ''];
        $this->actingAs($this->user('ADMIN'))->postJson('/api/inventory-adjustments', $payload)->assertUnprocessable()->assertJsonValidationErrors(['quantity', 'reason']);
    }

    public function test_adjustment_authentication_and_stronger_roles_are_enforced(): void
    {
        $payload = ['ingredient_id' => Ingredient::factory()->create()->id, 'quantity' => '1.000', 'business_date' => '2026-09-04', 'occurred_at' => now()->toISOString(), 'reason' => '補正'];
        $this->postJson('/api/inventory-adjustments', $payload)->assertUnauthorized();
        $this->actingAs($this->user('BUYER'))->postJson('/api/inventory-adjustments', $payload)->assertForbidden();
        $this->actingAs($this->user('USER'))->getJson('/api/inventory-adjustments')->assertForbidden();
    }

    public function test_adjustment_database_rejects_duplicate_source_but_allows_future_reverse_type(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create();
        $adjustmentId = $this->actingAs($user)->postJson('/api/inventory-adjustments', ['ingredient_id' => $ingredient->id, 'quantity' => '1.000', 'business_date' => '2026-09-04', 'occurred_at' => now()->toISOString(), 'reason' => '補正'])->assertCreated()->json('data.id');
        StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::OtherOut, 'quantity' => '-1.000', 'unit_cost' => '0.1200', 'reference_type' => 'INVENTORY_ADJUSTMENT', 'reference_id' => $adjustmentId, 'occurred_at' => now(), 'business_date' => '2026-09-04', 'reason' => '将来の取消', 'created_by' => $user->id]);
        $this->assertDatabaseCount('stock_movements', 2);
        $movement = StockMovement::query()->where('movement_type', 'ADJUSTMENT')->firstOrFail();
        $this->expectException(QueryException::class);
        StockMovement::query()->create($movement->only(['ingredient_id', 'movement_type', 'quantity', 'unit_cost', 'reference_type', 'reference_id', 'occurred_at', 'business_date', 'reason', 'created_by']));
    }
}
