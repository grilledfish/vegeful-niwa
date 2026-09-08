<?php

namespace Tests\Feature;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Enums\StockMovementType;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MvpAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_release_smoke_covers_purchase_receipt_sale_and_daily_truth(): void
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->where('code', 'ADMIN')->firstOrFail());
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '100.0000', 'base_unit' => 'kg']);
        $supplier = Supplier::factory()->create();
        $recipe = Recipe::factory()->create(['type' => RecipeType::Standard, 'created_by' => $admin->id]);
        $version = RecipeVersion::factory()->create([
            'recipe_id' => $recipe->id,
            'version_no' => 1,
            'status' => RecipeVersionStatus::Active,
            'published_at' => now(),
            'created_by' => $admin->id,
        ]);
        RecipeVersionItem::factory()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => '1.000']);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id, 'selling_price' => '300.00']);

        $purchaseId = $this->actingAs($admin)->postJson('/api/purchases', [
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-09-08',
            'expected_date' => '2026-09-08',
            'items' => [['ingredient_id' => $ingredient->id, 'quantity' => '10.000', 'unit_price' => '100.0000']],
        ])->assertCreated()->json('data.id');
        $this->actingAs($admin)->postJson("/api/purchases/{$purchaseId}/confirm")->assertOk();

        $purchaseItemId = PurchaseItem::query()->where('purchase_id', $purchaseId)->value('id');
        $receiptId = $this->actingAs($admin)->postJson('/api/receipts', [
            'purchase_id' => $purchaseId,
            'received_at' => '2026-09-08T09:00:00+09:00',
            'business_date' => '2026-09-08',
            'items' => [[
                'purchase_item_id' => $purchaseItemId,
                'quantity' => '8.000',
                'unit_price' => '100.0000',
                'inspection_loss_quantity' => '2.000',
                'inspection_loss_reason' => 'DAMAGE',
            ]],
        ])->assertCreated()->json('data.id');
        $this->actingAs($admin)->postJson("/api/receipts/{$receiptId}/confirm")->assertOk();

        $saleId = $this->actingAs($admin)->postJson('/api/sales', ['sold_at' => '2026-09-08T12:00:00+09:00'])->assertCreated()->json('data.id');
        $this->actingAs($admin)->postJson("/api/sales/{$saleId}/items", ['product_id' => $product->id, 'quantity' => '2.000'])->assertCreated();
        $saleResponse = $this->actingAs($admin)->postJson("/api/sales/{$saleId}/confirm")->assertOk();
        $saleResponse->assertJsonPath('data.total_amount', '600.00')->assertJsonPath('data.total_cost', '200.00')->assertJsonPath('data.gross_profit', '400.00');

        $saleItemId = $saleResponse->json('data.items.0.id');
        $this->assertDatabaseHas('sale_item_costs', ['sale_item_id' => $saleItemId, 'quantity' => '2.000', 'unit_cost' => '100.0000', 'cost' => '200.00']);
        $this->assertSame(1, StockMovement::query()->where('movement_type', StockMovementType::Purchase)->count());
        $this->assertSame(1, StockMovement::query()->where('movement_type', StockMovementType::Sale)->count());

        $this->actingAs($admin)->getJson('/api/dashboard/daily-operations?business_date=2026-09-08')->assertOk()
            ->assertJsonPath('data.sales.amount', '600.00')
            ->assertJsonPath('data.sales.cost', '200.00')
            ->assertJsonPath('data.sales.gross_profit', '400.00')
            ->assertJsonPath('data.purchases.received_amount', '800.00');
        $this->assertSame('100.0000', $ingredient->fresh()->moving_avg_cost);
        $this->assertSame('6.000', bcadd((string) StockMovement::query()->where('ingredient_id', $ingredient->id)->sum('quantity'), '0.000', 3));
    }

    public function test_production_health_and_user_boundary_are_available(): void
    {
        $this->get('/up')->assertOk();

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', 'USER')->firstOrFail());
        $this->actingAs($user)->getJson('/api/dashboard/daily-operations')->assertForbidden();
    }
}
