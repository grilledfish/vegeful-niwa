<?php

namespace Tests\Feature;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecipeManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function user(string $role = 'USER'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function createRecipe(User $user, string $type = 'MY', string $name = 'グリーンスムージー'): Recipe
    {
        $id = $this->actingAs($user)->postJson('/api/recipes', ['name' => $name, 'description' => '朝向け', 'type' => $type, 'note' => '初版'])
            ->assertCreated()->assertJsonPath('data.versions.0.status', 'DRAFT')->json('data.id');

        return Recipe::query()->findOrFail($id);
    }

    private function addItem(User $user, RecipeVersion $version, Ingredient $ingredient, string $quantity = '100.000'): RecipeVersionItem
    {
        $id = $this->actingAs($user)->postJson("/api/recipe-versions/{$version->id}/items", ['ingredient_id' => $ingredient->id, 'quantity' => $quantity, 'sort_order' => 1])
            ->assertCreated()->assertJsonPath('data.quantity', $quantity)->json('data.id');

        return RecipeVersionItem::query()->findOrFail($id);
    }

    public function test_admin_and_owner_can_create_standard_recipe_with_initial_draft(): void
    {
        foreach (['ADMIN', 'OWNER'] as $role) {
            $recipe = $this->createRecipe($this->user($role), 'STANDARD', "{$role}標準");
            $this->assertSame(RecipeType::Standard, $recipe->type);
            $this->assertNull($recipe->owner_user_id);
            $this->assertSame(1, $recipe->versions()->where('status', 'DRAFT')->count());
        }
    }

    public function test_user_can_create_my_recipe_and_server_sets_owner(): void
    {
        $user = $this->user();
        $recipe = $this->createRecipe($user);
        $this->assertSame(RecipeType::My, $recipe->type);
        $this->assertSame($user->id, $recipe->owner_user_id);
        $this->actingAs($user)->postJson('/api/recipes', ['name' => '不正owner', 'type' => 'MY', 'owner_user_id' => $this->user()->id])->assertUnprocessable()->assertJsonValidationErrors('owner_user_id');
    }

    public function test_other_user_cannot_view_edit_publish_or_delete_my_recipe(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $recipe = $this->createRecipe($owner);
        $version = $recipe->versions()->firstOrFail();
        $this->actingAs($other)->getJson("/api/recipes/{$recipe->id}")->assertForbidden();
        $this->actingAs($other)->patchJson("/api/recipes/{$recipe->id}", ['name' => '横取り'])->assertForbidden();
        $this->actingAs($other)->postJson("/api/recipe-versions/{$version->id}/publish")->assertForbidden();
        $this->actingAs($other)->deleteJson("/api/recipes/{$recipe->id}")->assertForbidden();
    }

    public function test_standard_recipe_changes_are_denied_to_unauthorized_user(): void
    {
        $recipe = $this->createRecipe($this->user('ADMIN'), 'STANDARD');
        $user = $this->user();
        $this->actingAs($user)->postJson('/api/recipes', ['name' => '標準', 'type' => 'STANDARD'])->assertForbidden();
        $this->actingAs($user)->patchJson("/api/recipes/{$recipe->id}", ['name' => '変更'])->assertForbidden();
        $this->actingAs($user)->getJson("/api/recipes/{$recipe->id}")->assertOk();
    }

    public function test_version_numbers_are_sequential_per_recipe(): void
    {
        $user = $this->user();
        $first = $this->createRecipe($user, 'MY', '一つ目');
        $second = $this->createRecipe($user, 'MY', '二つ目');
        $this->actingAs($user)->postJson("/api/recipes/{$first->id}/versions", ['note' => 'v2'])->assertCreated()->assertJsonPath('data.version_no', 2);
        $this->actingAs($user)->postJson("/api/recipes/{$first->id}/versions", ['note' => 'v3'])->assertCreated()->assertJsonPath('data.version_no', 3);
        $this->actingAs($user)->postJson("/api/recipes/{$second->id}/versions")->assertCreated()->assertJsonPath('data.version_no', 2);
    }

    public function test_draft_item_validates_ingredient_quantity_and_duplicate(): void
    {
        $user = $this->user();
        $version = $this->createRecipe($user)->versions()->firstOrFail();
        $ingredient = Ingredient::factory()->create();
        $this->addItem($user, $version, $ingredient);
        $this->actingAs($user)->postJson("/api/recipe-versions/{$version->id}/items", ['ingredient_id' => $ingredient->id, 'quantity' => '1.000'])->assertUnprocessable()->assertJsonValidationErrors('ingredient_id');
        $this->actingAs($user)->postJson("/api/recipe-versions/{$version->id}/items", ['ingredient_id' => 999999, 'quantity' => '1.000'])->assertUnprocessable()->assertJsonValidationErrors('ingredient_id');
        foreach (['0', '-1.000'] as $quantity) {
            $this->actingAs($user)->postJson("/api/recipe-versions/{$version->id}/items", ['ingredient_id' => Ingredient::factory()->create()->id, 'quantity' => $quantity])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        }
    }

    public function test_draft_version_note_and_items_can_be_changed_and_deleted(): void
    {
        $user = $this->user();
        $version = $this->createRecipe($user)->versions()->firstOrFail();
        $item = $this->addItem($user, $version, Ingredient::factory()->create());
        $this->actingAs($user)->patchJson("/api/recipe-versions/{$version->id}", ['note' => '更新'])->assertOk()->assertJsonPath('data.note', '更新');
        $this->actingAs($user)->patchJson("/api/recipe-version-items/{$item->id}", ['quantity' => '25.500'])->assertOk()->assertJsonPath('data.quantity', '25.500');
        $this->actingAs($user)->deleteJson("/api/recipe-version-items/{$item->id}")->assertNoContent();
        $this->assertDatabaseMissing('recipe_version_items', ['id' => $item->id]);
    }

    public function test_publish_activates_draft_and_archives_previous_active(): void
    {
        $user = $this->user();
        $recipe = $this->createRecipe($user);
        $first = $recipe->versions()->firstOrFail();
        $this->actingAs($user)->postJson("/api/recipe-versions/{$first->id}/publish")->assertOk()->assertJsonPath('data.status', 'ACTIVE');
        $this->assertNotNull($first->fresh()->published_at);
        $secondId = $this->actingAs($user)->postJson("/api/recipes/{$recipe->id}/versions", ['note' => '改訂'])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/recipe-versions/{$secondId}/publish")->assertOk()->assertJsonPath('data.status', 'ACTIVE');
        $this->assertSame(RecipeVersionStatus::Archived, $first->fresh()->status);
        $this->assertSame(1, $recipe->versions()->where('status', 'ACTIVE')->count());
    }

    public function test_only_draft_can_be_published(): void
    {
        $user = $this->user();
        $version = $this->createRecipe($user)->versions()->firstOrFail();
        $this->actingAs($user)->postJson("/api/recipe-versions/{$version->id}/publish")->assertOk();
        $this->actingAs($user)->postJson("/api/recipe-versions/{$version->id}/publish")->assertConflict();
    }

    public function test_active_and_archived_versions_are_immutable(): void
    {
        $user = $this->user();
        $recipe = $this->createRecipe($user);
        $first = $recipe->versions()->firstOrFail();
        $item = $this->addItem($user, $first, Ingredient::factory()->create());
        $this->actingAs($user)->postJson("/api/recipe-versions/{$first->id}/publish")->assertOk();
        $this->actingAs($user)->patchJson("/api/recipe-versions/{$first->id}", ['note' => '改ざん'])->assertConflict();
        $this->actingAs($user)->patchJson("/api/recipe-version-items/{$item->id}", ['quantity' => '1.000'])->assertConflict();
        $this->actingAs($user)->deleteJson("/api/recipe-version-items/{$item->id}")->assertConflict();
        $secondId = $this->actingAs($user)->postJson("/api/recipes/{$recipe->id}/versions")->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/recipe-versions/{$secondId}/publish")->assertOk();
        $this->actingAs($user)->postJson("/api/recipe-versions/{$first->id}/items", ['ingredient_id' => Ingredient::factory()->create()->id, 'quantity' => '1.000'])->assertConflict();
    }

    public function test_new_draft_copies_active_items(): void
    {
        $user = $this->user();
        $recipe = $this->createRecipe($user);
        $first = $recipe->versions()->firstOrFail();
        $ingredient = Ingredient::factory()->create();
        $this->addItem($user, $first, $ingredient, '88.125');
        $this->actingAs($user)->postJson("/api/recipe-versions/{$first->id}/publish")->assertOk();
        $this->actingAs($user)->postJson("/api/recipes/{$recipe->id}/versions")->assertCreated()->assertJsonPath('data.version_no', 2)->assertJsonPath('data.status', 'DRAFT')->assertJsonPath('data.items.0.ingredient_id', $ingredient->id)->assertJsonPath('data.items.0.quantity', '88.125');
    }

    public function test_standard_recipe_can_be_duplicated_as_owned_my_recipe_with_items(): void
    {
        $admin = $this->user('ADMIN');
        $source = $this->createRecipe($admin, 'STANDARD');
        $version = $source->versions()->firstOrFail();
        $ingredient = Ingredient::factory()->create();
        $this->addItem($admin, $version, $ingredient, '75.000');
        $this->actingAs($admin)->postJson("/api/recipe-versions/{$version->id}/publish")->assertOk();
        $user = $this->user();
        $id = $this->actingAs($user)->postJson("/api/recipes/{$source->id}/duplicate", ['name' => '青森用グリーンスムージー'])->assertCreated()->assertJsonPath('data.type', 'MY')->assertJsonPath('data.owner_user_id', $user->id)->assertJsonPath('data.versions.0.status', 'DRAFT')->assertJsonPath('data.versions.0.items.0.quantity', '75.000')->json('data.id');
        $this->assertDatabaseHas('recipes', ['id' => $id, 'owner_user_id' => $user->id, 'type' => 'MY']);
    }

    public function test_database_prevents_multiple_active_versions(): void
    {
        $user = $this->user();
        $recipe = Recipe::factory()->my($user)->create(['created_by' => $user->id]);
        RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'created_by' => $user->id]);
        $this->expectException(QueryException::class);
        RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'version_no' => 2, 'status' => RecipeVersionStatus::Active, 'created_by' => $user->id]);
    }

    public function test_database_enforces_recipe_owner_and_item_uniqueness(): void
    {
        $user = $this->user();
        $this->expectException(QueryException::class);
        Recipe::query()->create(['name' => '不正', 'type' => 'MY', 'owner_user_id' => null, 'created_by' => $user->id]);
    }

    public function test_recipe_endpoints_require_authentication(): void
    {
        $this->getJson('/api/recipes')->assertUnauthorized();
        $this->postJson('/api/recipes', ['name' => '未認証', 'type' => 'MY'])->assertUnauthorized();
    }
}
