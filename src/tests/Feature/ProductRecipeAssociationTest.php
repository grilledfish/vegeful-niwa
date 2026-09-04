<?php

namespace Tests\Feature;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductRecipeAssociationTest extends TestCase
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

    private function standardRecipe(User $user, bool $active = true, string $name = '標準スムージー'): Recipe
    {
        $recipe = Recipe::factory()->create(['name' => $name, 'type' => RecipeType::Standard, 'owner_user_id' => null, 'created_by' => $user->id]);
        RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => $active ? RecipeVersionStatus::Active : RecipeVersionStatus::Draft, 'published_at' => $active ? now() : null, 'created_by' => $user->id]);

        return $recipe;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge(['product_code' => 'PRD-RCP', 'name' => 'レシピ商品', 'category_code' => 'SMOOTHIE', 'selling_price' => '700.00', 'tax_rate' => '0.0800', 'active' => true], $overrides);
    }

    public function test_product_can_be_created_with_active_standard_recipe(): void
    {
        $user = $this->user();
        $recipe = $this->standardRecipe($user);
        $id = $this->actingAs($user)->postJson('/api/products', $this->payload(['standard_recipe_id' => $recipe->id]))
            ->assertCreated()->assertJsonPath('data.standard_recipe.id', $recipe->id)->assertJsonPath('data.standard_recipe.active_version_no', 1)->json('data.id');
        $this->assertDatabaseHas('products', ['id' => $id, 'standard_recipe_id' => $recipe->id]);
    }

    public function test_my_recipe_cannot_be_assigned_to_product(): void
    {
        $user = $this->user();
        $recipe = Recipe::factory()->my($user)->create(['created_by' => $user->id]);
        RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'status' => RecipeVersionStatus::Active, 'published_at' => now(), 'created_by' => $user->id]);
        $this->actingAs($user)->postJson('/api/products', $this->payload(['standard_recipe_id' => $recipe->id]))->assertUnprocessable()->assertJsonValidationErrors('standard_recipe_id');
        $this->assertDatabaseMissing('products', ['product_code' => 'PRD-RCP']);
    }

    public function test_standard_recipe_without_active_version_cannot_be_assigned(): void
    {
        $user = $this->user();
        $recipe = $this->standardRecipe($user, false);
        $this->actingAs($user)->postJson('/api/products', $this->payload(['standard_recipe_id' => $recipe->id]))->assertUnprocessable()->assertJsonValidationErrors('standard_recipe_id');
    }

    public function test_recipe_can_be_changed_and_cleared(): void
    {
        $user = $this->user();
        $first = $this->standardRecipe($user, true, '標準A');
        $second = $this->standardRecipe($user, true, '標準B');
        $product = Product::factory()->create(['standard_recipe_id' => $first->id]);
        $this->actingAs($user)->patchJson("/api/products/{$product->id}", ['standard_recipe_id' => $second->id])->assertOk()->assertJsonPath('data.standard_recipe.name', '標準B');
        $this->actingAs($user)->patchJson("/api/products/{$product->id}", ['standard_recipe_id' => null])->assertOk()->assertJsonPath('data.standard_recipe', null);
        $this->assertNull($product->fresh()->standard_recipe_id);
    }

    public function test_nonexistent_recipe_is_rejected(): void
    {
        $this->actingAs($this->user())->postJson('/api/products', $this->payload(['standard_recipe_id' => 999999]))->assertUnprocessable()->assertJsonValidationErrors('standard_recipe_id');
    }

    public function test_product_detail_and_list_include_recipe_and_active_version(): void
    {
        $user = $this->user();
        $recipe = $this->standardRecipe($user);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id]);
        $this->assertTrue($product->standardRecipe->is($recipe));
        $this->assertSame(1, $product->standardRecipe->activeVersion->version_no);
        $this->actingAs($user)->getJson("/api/products/{$product->id}")->assertOk()->assertJsonPath('data.standard_recipe.id', $recipe->id)->assertJsonPath('data.standard_recipe.active_version_id', $recipe->activeVersion->id);
        $this->actingAs($user)->getJson('/api/products')->assertOk()->assertJsonPath('data.0.standard_recipe.name', $recipe->name)->assertJsonPath('data.0.standard_recipe.active_version_no', 1);
    }

    public function test_publishing_new_version_changes_product_active_version_without_product_update(): void
    {
        $user = $this->user();
        $recipe = $this->standardRecipe($user);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id]);
        $beforeUpdatedAt = $product->updated_at;
        $versionId = $this->actingAs($user)->postJson("/api/recipes/{$recipe->id}/versions", ['note' => 'v2'])->assertCreated()->assertJsonPath('data.version_no', 2)->json('data.id');
        $this->actingAs($user)->postJson("/api/recipe-versions/{$versionId}/publish")->assertOk()->assertJsonPath('data.status', 'ACTIVE');
        $this->actingAs($user)->getJson("/api/products/{$product->id}")->assertOk()->assertJsonPath('data.standard_recipe.active_version_id', $versionId)->assertJsonPath('data.standard_recipe.active_version_no', 2);
        $this->assertTrue($product->fresh()->updated_at->equalTo($beforeUpdatedAt));
        $this->assertFalse(Schema::hasColumn('products', 'recipe_version_id'));
    }

    public function test_product_recipe_selector_only_returns_active_standard_recipes(): void
    {
        $admin = $this->user();
        $available = $this->standardRecipe($admin, true, '利用可能');
        $this->standardRecipe($admin, false, '下書きのみ');
        $owner = $this->user('USER');
        $my = Recipe::factory()->my($owner)->create(['name' => 'マイレシピ', 'created_by' => $owner->id]);
        RecipeVersion::factory()->create(['recipe_id' => $my->id, 'status' => RecipeVersionStatus::Active, 'published_at' => now(), 'created_by' => $owner->id]);
        $this->actingAs($admin)->getJson('/api/product-recipes')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $available->id)->assertJsonPath('data.0.active_version_no', 1);
    }

    public function test_user_without_product_update_permission_cannot_change_recipe(): void
    {
        $admin = $this->user();
        $recipe = $this->standardRecipe($admin);
        $product = Product::factory()->create();
        $this->actingAs($this->user('REVIEWER'))->patchJson("/api/products/{$product->id}", ['standard_recipe_id' => $recipe->id])->assertForbidden();
        $this->actingAs($this->user('USER'))->getJson('/api/product-recipes')->assertForbidden();
        $this->assertNull($product->fresh()->standard_recipe_id);
    }

    public function test_existing_product_create_and_update_work_without_recipe(): void
    {
        $user = $this->user();
        $id = $this->actingAs($user)->postJson('/api/products', $this->payload())->assertCreated()->assertJsonPath('data.standard_recipe_id', null)->json('data.id');
        $this->actingAs($user)->patchJson("/api/products/{$id}", ['name' => '更新済み'])->assertOk()->assertJsonPath('data.name', '更新済み')->assertJsonPath('data.standard_recipe_id', null);
    }

    public function test_deleting_unpublished_recipe_nulls_product_foreign_key(): void
    {
        $user = $this->user();
        $recipe = $this->standardRecipe($user, false);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id]);
        $this->actingAs($user)->deleteJson("/api/recipes/{$recipe->id}")->assertNoContent();
        $this->assertNull($product->fresh()->standard_recipe_id);
    }
}
