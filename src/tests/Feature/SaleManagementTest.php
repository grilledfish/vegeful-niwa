<?php

namespace Tests\Feature;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Enums\SaleStatus;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaleManagementTest extends TestCase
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
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function recipeProduct(User $user, string $price = '650.00'): array
    {
        $recipe = Recipe::factory()->create(['type' => RecipeType::Standard, 'owner_user_id' => null, 'created_by' => $user->id]);
        $version = RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'published_at' => now(), 'created_by' => $user->id]);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id, 'selling_price' => $price]);

        return [$product, $recipe, $version];
    }

    private function createSale(User $user, array $overrides = []): Sale
    {
        $id = $this->actingAs($user)->postJson('/api/sales', array_merge(['sold_at' => '2026-09-05T12:00:00+09:00', 'note' => '店頭販売'], $overrides))
            ->assertCreated()->assertJsonPath('data.status', 'DRAFT')->assertJsonPath('data.total_amount', '0.00')->json('data.id');

        return Sale::query()->findOrFail($id);
    }

    private function addItem(User $user, Sale $sale, Product $product, string $quantity = '1.000'): SaleItem
    {
        $id = $this->actingAs($user)->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => $quantity])
            ->assertCreated()->json('data.id');

        return SaleItem::query()->findOrFail($id);
    }

    public function test_draft_sale_and_item_can_be_created_with_fixed_product_values(): void
    {
        $user = $this->user('INPUT');
        [$product, , $version] = $this->recipeProduct($user, '123.45');
        $sale = $this->createSale($user);
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => '3.333'])
            ->assertCreated()->assertJsonPath('data.recipe_version_id', $version->id)->assertJsonPath('data.unit_price', '123.45')->assertJsonPath('data.amount', '411.46');
        $this->assertDatabaseHas('sale_items', ['sale_id' => $sale->id, 'product_id' => $product->id, 'recipe_version_id' => $version->id]);
    }

    public function test_client_cannot_supply_snapshot_or_amount_fields(): void
    {
        $user = $this->user();
        [$product, , $version] = $this->recipeProduct($user);
        $sale = $this->createSale($user);
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => '1.000', 'recipe_version_id' => $version->id, 'unit_price' => '1.00', 'amount' => '1.00'])
            ->assertUnprocessable()->assertJsonValidationErrors(['recipe_version_id', 'unit_price', 'amount']);
        $this->assertDatabaseCount('sale_items', 0);
    }

    public function test_product_without_recipe_can_be_sold_with_null_version(): void
    {
        $user = $this->user();
        $sale = $this->createSale($user);
        $product = Product::factory()->create(['standard_recipe_id' => null]);
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => '2.000'])
            ->assertCreated()->assertJsonPath('data.recipe_version_id', null)->assertJsonPath('data.recipe_version', null);
    }

    public function test_product_with_recipe_but_without_active_version_is_rejected(): void
    {
        $user = $this->user();
        $recipe = Recipe::factory()->create(['type' => RecipeType::Standard, 'owner_user_id' => null, 'created_by' => $user->id]);
        RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'status' => RecipeVersionStatus::Draft, 'created_by' => $user->id]);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id]);
        $sale = $this->createSale($user);
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => '1.000'])->assertConflict();
        $this->assertDatabaseCount('sale_items', 0);
    }

    public function test_nonpositive_quantity_is_rejected(): void
    {
        $user = $this->user();
        $sale = $this->createSale($user);
        $product = Product::factory()->create();
        foreach (['0', '-1.000'] as $quantity) {
            $this->actingAs($user)->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => $quantity])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        }
    }

    public function test_product_price_and_recipe_version_remain_fixed_after_master_changes(): void
    {
        $user = $this->user();
        [$product, $recipe, $versionOne] = $this->recipeProduct($user, '500.00');
        $sale = $this->createSale($user);
        $oldItem = $this->addItem($user, $sale, $product);
        $product->update(['selling_price' => '700.00']);
        $versionTwoId = $this->actingAs($user)->postJson("/api/recipes/{$recipe->id}/versions")->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/recipe-versions/{$versionTwoId}/publish")->assertOk();
        $newItem = $this->addItem($user, $sale, $product);
        $this->assertSame('500.00', $oldItem->fresh()->unit_price);
        $this->assertSame($versionOne->id, $oldItem->fresh()->recipe_version_id);
        $this->assertSame('700.00', $newItem->unit_price);
        $this->assertSame($versionTwoId, $newItem->recipe_version_id);
    }

    public function test_draft_item_product_change_refixes_version_price_and_amount(): void
    {
        $user = $this->user();
        [$first] = $this->recipeProduct($user, '100.00');
        [$second, , $secondVersion] = $this->recipeProduct($user, '250.00');
        $sale = $this->createSale($user);
        $item = $this->addItem($user, $sale, $first, '2.000');
        $this->actingAs($user)->patchJson("/api/sale-items/{$item->id}", ['product_id' => $second->id, 'quantity' => '3.000'])
            ->assertOk()->assertJsonPath('data.recipe_version_id', $secondVersion->id)->assertJsonPath('data.unit_price', '250.00')->assertJsonPath('data.amount', '750.00');
    }

    public function test_draft_sale_and_item_can_be_updated_and_item_deleted(): void
    {
        $user = $this->user('INPUT');
        $sale = $this->createSale($user);
        $item = $this->addItem($user, $sale, Product::factory()->create(['selling_price' => '80.00']));
        $this->actingAs($user)->patchJson("/api/sales/{$sale->id}", ['sold_at' => '2026-09-05T15:00:00+09:00', 'note' => '更新'])->assertOk()->assertJsonPath('data.note', '更新');
        $this->actingAs($user)->patchJson("/api/sale-items/{$item->id}", ['quantity' => '2.500'])->assertOk()->assertJsonPath('data.amount', '200.00');
        $this->actingAs($user)->deleteJson("/api/sale-items/{$item->id}")->assertNoContent();
        $this->assertDatabaseMissing('sale_items', ['id' => $item->id]);
    }

    public function test_sale_without_items_cannot_be_confirmed(): void
    {
        $user = $this->user();
        $sale = $this->createSale($user);
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertConflict();
        $this->assertSame(SaleStatus::Draft, $sale->fresh()->status);
    }

    public function test_draft_sale_can_be_confirmed_with_auditable_fields(): void
    {
        $user = $this->user('OWNER');
        $sale = $this->createSale($user);
        $this->addItem($user, $sale, Product::factory()->create());
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk()->assertJsonPath('data.status', 'CONFIRMED')->assertJsonPath('data.confirmed_by', $user->id)->assertJsonPath('data.confirmer.display_name', $user->display_name);
        $this->assertNotNull($sale->fresh()->confirmed_at);
    }

    public function test_confirmed_sale_header_and_items_are_immutable_and_cannot_reconfirm(): void
    {
        $user = $this->user();
        $sale = $this->createSale($user);
        $item = $this->addItem($user, $sale, Product::factory()->create());
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertOk();
        $this->actingAs($user)->patchJson("/api/sales/{$sale->id}", ['note' => '改ざん'])->assertConflict();
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/items", ['product_id' => Product::factory()->create()->id, 'quantity' => '1.000'])->assertConflict();
        $this->actingAs($user)->patchJson("/api/sale-items/{$item->id}", ['quantity' => '2.000'])->assertConflict();
        $this->actingAs($user)->deleteJson("/api/sale-items/{$item->id}")->assertConflict();
        $this->actingAs($user)->postJson("/api/sales/{$sale->id}/confirm")->assertConflict();
        $this->actingAs($user)->deleteJson("/api/sales/{$sale->id}")->assertConflict();
    }

    public function test_draft_sale_can_be_deleted_with_items(): void
    {
        $user = $this->user('INPUT');
        $sale = $this->createSale($user);
        $item = $this->addItem($user, $sale, Product::factory()->create());
        $this->actingAs($user)->deleteJson("/api/sales/{$sale->id}")->assertNoContent();
        $this->assertDatabaseMissing('sales', ['id' => $sale->id]);
        $this->assertDatabaseMissing('sale_items', ['id' => $item->id]);
    }

    public function test_sale_resource_contains_fixed_recipe_and_exact_total(): void
    {
        $user = $this->user();
        [$product, $recipe, $version] = $this->recipeProduct($user, '120.00');
        $sale = $this->createSale($user);
        $this->addItem($user, $sale, $product, '2.000');
        $this->addItem($user, $sale, Product::factory()->create(['selling_price' => '30.50']), '3.000');
        $this->actingAs($user)->getJson("/api/sales/{$sale->id}")->assertOk()->assertJsonPath('data.total_amount', '331.50')->assertJsonPath('data.item_count', 2)->assertJsonPath('data.items.0.recipe_version.id', $version->id)->assertJsonPath('data.items.0.recipe_version.recipe_name', $recipe->name);
        $this->actingAs($user)->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.total_amount', '331.50');
    }

    public function test_unauthorized_roles_cannot_use_sales_and_reviewer_is_read_only(): void
    {
        $sale = Sale::factory()->create(['created_by' => $this->user()->id]);
        $this->getJson('/api/sales')->assertUnauthorized();
        $this->actingAs($this->user('USER'))->getJson('/api/sales')->assertForbidden();
        $reviewer = $this->user('REVIEWER');
        $this->actingAs($reviewer)->getJson('/api/sales')->assertOk();
        $this->actingAs($reviewer)->patchJson("/api/sales/{$sale->id}", ['note' => '不可'])->assertForbidden();
        $this->actingAs($this->user('BUYER'))->postJson('/api/sales', ['sold_at' => now()->toISOString()])->assertForbidden();
    }

    public function test_database_constraints_and_foreign_keys_protect_sale_history(): void
    {
        $user = $this->user();
        [$product, , $version] = $this->recipeProduct($user);
        $sale = Sale::factory()->create(['created_by' => $user->id]);
        SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id, 'recipe_version_id' => $version->id]);
        try {
            $product->delete();
            $this->fail('Product delete must be restricted.');
        } catch (QueryException) {
        }
        $this->expectException(QueryException::class);
        DB::table('sale_items')->insert(['sale_id' => $sale->id, 'product_id' => $product->id, 'quantity' => 0, 'unit_price' => 1, 'amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }
}
