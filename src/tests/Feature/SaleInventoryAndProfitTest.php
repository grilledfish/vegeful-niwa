<?php

namespace Tests\Feature;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemCost;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaleInventoryAndProfitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', 'ADMIN')->firstOrFail());

        return $user;
    }

    private function recipeProduct(User $user, array $ingredientQuantities, string $price = '100.00'): array
    {
        $recipe = Recipe::factory()->create(['type' => RecipeType::Standard, 'owner_user_id' => null, 'created_by' => $user->id]);
        $version = RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'published_at' => now(), 'created_by' => $user->id]);
        foreach ($ingredientQuantities as [$ingredient, $quantity]) {
            RecipeVersionItem::factory()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => $quantity]);
        }
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id, 'selling_price' => $price]);

        return [$product, $recipe, $version];
    }

    private function draftSale(User $user, array $items): Sale
    {
        $sale = Sale::factory()->create(['status' => SaleStatus::Draft, 'sold_at' => '2026-09-05 03:00:00', 'created_by' => $user->id, 'negative_stock_reason' => 'テスト販売理由']);
        foreach ($items as [$product, $version, $quantity]) {
            SaleItem::factory()->create([
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'recipe_version_id' => $version?->id,
                'quantity' => $quantity,
                'unit_price' => $product->selling_price,
                'amount' => bcadd(bcmul($quantity, $product->selling_price, 5), '0.005', 2),
            ]);
        }

        return $sale;
    }

    public function test_confirm_creates_negative_sale_movement_and_cost_snapshot(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '160.0000', 'base_unit' => 'kg']);
        [$product, , $version] = $this->recipeProduct($user, [[$ingredient, '0.250']], '100.00');
        $sale = $this->draftSale($user, [[$product, $version, '3.000']]);

        $response = $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")
            ->assertOk()->assertJsonPath('data.status', 'CONFIRMED')
            ->assertJsonPath('data.items.0.cost_breakdown.0.quantity', '0.750')
            ->assertJsonPath('data.items.0.cost_breakdown.0.unit_cost', '160.0000')
            ->assertJsonPath('data.items.0.cost_breakdown.0.cost', '120.00');

        $itemId = $response->json('data.items.0.id');
        $this->assertDatabaseHas('sale_item_costs', ['sale_item_id' => $itemId, 'ingredient_id' => $ingredient->id, 'quantity' => '0.750', 'unit_cost' => '160.0000', 'cost' => '120.00']);
        $movement = StockMovement::query()->sole();
        $this->assertSame(StockMovementType::Sale, $movement->movement_type);
        $this->assertSame('-0.750', $movement->quantity);
        $this->assertSame('160.0000', $movement->unit_cost);
        $this->assertSame('SALE_ITEM', $movement->reference_type);
        $this->assertSame($itemId, $movement->reference_id);
    }

    public function test_multiple_items_and_ingredients_are_expanded_with_exact_costs(): void
    {
        $user = $this->admin();
        $banana = Ingredient::factory()->create(['moving_avg_cost' => '200.0000']);
        $milk = Ingredient::factory()->create(['moving_avg_cost' => '80.0000']);
        [$firstProduct, , $firstVersion] = $this->recipeProduct($user, [[$banana, '0.500'], [$milk, '0.250']], '300.00');
        [$secondProduct, , $secondVersion] = $this->recipeProduct($user, [[$banana, '0.300']], '200.00');
        $sale = $this->draftSale($user, [[$firstProduct, $firstVersion, '1.000'], [$secondProduct, $secondVersion, '1.000']]);

        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk()
            ->assertJsonPath('data.total_amount', '500.00')
            ->assertJsonPath('data.total_cost', '180.00')
            ->assertJsonPath('data.gross_profit', '320.00')
            ->assertJsonPath('data.gross_margin_percent', '64.00');

        $this->assertCount(2, StockMovement::query()->where('ingredient_id', $banana->id)->get());
        $bananaQuantity = StockMovement::query()->where('ingredient_id', $banana->id)->get()->reduce(fn (string $sum, StockMovement $row): string => bcadd($sum, $row->quantity, 3), '0.000');
        $this->assertSame('-0.800', $bananaQuantity);
        $this->assertDatabaseCount('sale_item_costs', 3);
    }

    public function test_cost_rounding_and_item_profit_are_exact(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '160.0000']);
        [$product, , $version] = $this->recipeProduct($user, [[$ingredient, '1.000']], '200.00');
        $sale = $this->draftSale($user, [[$product, $version, '3.333']]);

        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk()
            ->assertJsonPath('data.items.0.cost_of_goods_sold', '533.28')
            ->assertJsonPath('data.items.0.gross_profit', '133.32')
            ->assertJsonPath('data.items.0.gross_margin_percent', '20.00')
            ->assertJsonPath('data.total_cost', '533.28');
    }

    public function test_zero_amount_has_null_margin_without_division_by_zero(): void
    {
        $user = $this->admin();
        $product = Product::factory()->create(['selling_price' => '0.00', 'standard_recipe_id' => null]);
        $sale = $this->draftSale($user, [[$product, null, '1.000']]);

        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk()
            ->assertJsonPath('data.total_cost', '0.00')->assertJsonPath('data.gross_profit', '0.00')
            ->assertJsonPath('data.gross_margin_percent', null)->assertJsonPath('data.items.0.gross_margin_percent', null);
    }

    public function test_no_recipe_and_empty_recipe_confirm_without_inventory_or_cost(): void
    {
        $user = $this->admin();
        $plain = Product::factory()->create(['standard_recipe_id' => null]);
        [$empty, , $emptyVersion] = $this->recipeProduct($user, [], '150.00');
        $sale = $this->draftSale($user, [[$plain, null, '1.000'], [$empty, $emptyVersion, '2.000']]);

        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk()
            ->assertJsonPath('data.total_cost', '0.00')->assertJsonPath('data.items.0.cost_of_goods_sold', '0.00')
            ->assertJsonPath('data.items.1.cost_of_goods_sold', '0.00');
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('sale_item_costs', 0);
    }

    public function test_confirm_uses_fixed_version_not_current_active_version(): void
    {
        $user = $this->admin();
        $oldIngredient = Ingredient::factory()->create(['moving_avg_cost' => '100.0000']);
        $newIngredient = Ingredient::factory()->create(['moving_avg_cost' => '300.0000']);
        [$product, $recipe, $versionOne] = $this->recipeProduct($user, [[$oldIngredient, '1.000']]);
        $saleA = $this->draftSale($user, [[$product, $versionOne, '1.000']]);
        $versionTwo = RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'version_no' => 2, 'status' => RecipeVersionStatus::Draft, 'created_by' => $user->id]);
        RecipeVersionItem::factory()->create(['recipe_version_id' => $versionTwo->id, 'ingredient_id' => $newIngredient->id, 'quantity' => '1.000']);
        $this->actingAs($user)->postJson("/api/recipe-versions/{$versionTwo->id}/publish")->assertOk();
        $saleB = $this->draftSale($user, [[$product, $versionTwo, '1.000']]);

        $this->actingAs($user)->postJson("/api/sales/{$saleA->id}/confirm")->assertOk();
        $this->actingAs($user)->postJson("/api/sales/{$saleB->id}/confirm")->assertOk();
        $this->assertDatabaseHas('sale_item_costs', ['sale_item_id' => $saleA->items()->first()->id, 'ingredient_id' => $oldIngredient->id]);
        $this->assertDatabaseHas('sale_item_costs', ['sale_item_id' => $saleB->items()->first()->id, 'ingredient_id' => $newIngredient->id]);
    }

    public function test_confirmed_cost_is_unchanged_after_master_and_recipe_changes(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '120.0000']);
        [$product, , $version] = $this->recipeProduct($user, [[$ingredient, '2.000']], '500.00');
        $sale = $this->draftSale($user, [[$product, $version, '1.000']]);
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk();
        $ingredient->update(['moving_avg_cost' => '999.0000']);
        $version->items()->first()->update(['quantity' => '9.000']);

        $this->actingAs($user)->getJson("/api/sales/{$sale->id}")->assertOk()
            ->assertJsonPath('data.items.0.cost_breakdown.0.quantity', '2.000')
            ->assertJsonPath('data.items.0.cost_breakdown.0.unit_cost', '120.0000')
            ->assertJsonPath('data.items.0.cost_of_goods_sold', '240.00');
    }

    public function test_reconfirm_does_not_duplicate_movements_or_snapshots(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create();
        [$product, , $version] = $this->recipeProduct($user, [[$ingredient, '1.000']]);
        $sale = $this->draftSale($user, [[$product, $version, '1.000']]);
        $sale->update(['negative_stock_reason' => '入荷前の緊急販売']);
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk();
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertConflict();
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('sale_item_costs', 1);
    }

    public function test_database_prevents_duplicate_snapshot_and_sale_movement(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create();
        [$product, , $version] = $this->recipeProduct($user, [[$ingredient, '1.000']]);
        $sale = $this->draftSale($user, [[$product, $version, '1.000']]);
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk();
        $item = $sale->items()->first();

        try {
            SaleItemCost::factory()->create(['sale_item_id' => $item->id, 'ingredient_id' => $ingredient->id]);
            $this->fail('Duplicate cost snapshot must fail.');
        } catch (QueryException) {
        }
        $this->expectException(QueryException::class);
        StockMovement::query()->create(StockMovement::query()->firstOrFail()->only(['ingredient_id', 'movement_type', 'quantity', 'unit_cost', 'reference_type', 'reference_id', 'occurred_at', 'business_date', 'reason', 'created_by', 'created_at']));
    }

    public function test_movement_failure_rolls_back_snapshot_and_confirmation(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create();
        [$product, , $version] = $this->recipeProduct($user, [[$ingredient, '1.000']]);
        $sale = $this->draftSale($user, [[$product, $version, '1.000']]);
        $item = $sale->items()->first();
        StockMovement::query()->create([
            'ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::Sale,
            'quantity' => '-1.000', 'unit_cost' => $ingredient->moving_avg_cost,
            'reference_type' => 'SALE_ITEM', 'reference_id' => $item->id, 'occurred_at' => now(),
            'business_date' => '2026-09-05', 'reason' => '競合再現', 'created_by' => $user->id, 'created_at' => now(),
        ]);

        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertServerError();
        $this->assertSame(SaleStatus::Draft, $sale->fresh()->status);
        $this->assertDatabaseCount('sale_item_costs', 0);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_negative_inventory_is_allowed_with_traceable_sale_reason(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create();
        [$product, , $version] = $this->recipeProduct($user, [[$ingredient, '2.000']]);
        $sale = $this->draftSale($user, [[$product, $version, '1.000']]);

        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk();
        $movement = StockMovement::query()->sole();
        $this->assertSame('-2.000', $movement->quantity);
        $this->assertStringContainsString("販売 #{$sale->id}", $movement->reason);
    }

    public function test_draft_resource_has_unconfirmed_costs_and_no_cost_update_api_exists(): void
    {
        $user = $this->admin();
        $product = Product::factory()->create();
        $sale = $this->draftSale($user, [[$product, null, '1.000']]);
        $this->actingAs($user)->getJson("/api/sales/{$sale->id}")->assertOk()
            ->assertJsonPath('data.total_cost', null)->assertJsonPath('data.gross_profit', null)
            ->assertJsonPath('data.items.0.cost_of_goods_sold', null);
        $this->actingAs($user)->patchJson('/api/sale-item-costs/1', ['cost' => '0.00'])->assertNotFound();
    }

    public function test_sale_item_cost_database_checks_are_enforced(): void
    {
        $user = $this->admin();
        $ingredient = Ingredient::factory()->create();
        $item = SaleItem::factory()->create(['sale_id' => Sale::factory()->create(['created_by' => $user->id])->id]);

        $this->expectException(QueryException::class);
        DB::table('sale_item_costs')->insert([
            'sale_item_id' => $item->id, 'ingredient_id' => $ingredient->id,
            'quantity' => 0, 'unit_cost' => 0, 'cost' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
