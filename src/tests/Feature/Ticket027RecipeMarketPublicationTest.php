<?php

namespace Tests\Feature;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\Recipe;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Ticket027RecipeMarketPublicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_creator_submits_reviewer_approves_and_owner_publishes(): void
    {
        $creator = $this->user('USER');
        $reviewer = $this->user('REVIEWER');
        [$recipe, $version] = $this->myRecipe($creator);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $creator->id, 'title' => '公開候補', 'status' => 'DRAFT']);
        $headers = ['Idempotency-Key' => Str::uuid()->toString()];

        $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/submit", ['allergen_declared' => true, 'health_claims_checked' => true, 'rights_confirmed' => true, 'store_use_consent' => true, 'image_rights_confirmed' => true], $headers)->assertOk();
        $this->actingAs($reviewer)->postJson("/api/recipe-market/{$listing->id}/review", ['status' => 'APPROVED'], ['Idempotency-Key' => Str::uuid()->toString()])->assertOk();
        $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/publish", ['status' => 'PUBLIC'], ['Idempotency-Key' => Str::uuid()->toString()])->assertOk();

        $this->assertDatabaseHas('recipe_market_listings', ['id' => $listing->id, 'status' => 'PUBLIC']);
        $this->assertDatabaseHas('recipe_market_reviews', ['recipe_market_listing_id' => $listing->id, 'status' => 'APPROVED', 'reviewed_by' => $reviewer->id]);
        $this->actingAs($creator)->getJson('/api/recipe-market')->assertOk()->assertJsonPath('data.data.0.id', $listing->id);
    }

    public function test_unapproved_publish_and_self_review_are_rejected(): void
    {
        $creator = $this->user('USER');
        [$recipe, $version] = $this->myRecipe($creator);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $creator->id, 'title' => '未承認', 'status' => 'PRIVATE']);

        $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/publish", [], ['Idempotency-Key' => Str::uuid()->toString()])->assertStatus(409);
        $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/submit", ['allergen_declared' => true, 'health_claims_checked' => true, 'rights_confirmed' => true, 'store_use_consent' => true, 'image_rights_confirmed' => true], ['Idempotency-Key' => Str::uuid()->toString()])->assertOk();
        $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/review", ['status' => 'APPROVED'], ['Idempotency-Key' => Str::uuid()->toString()])->assertStatus(403);
    }

    public function test_listing_recipe_version_mismatch_and_archived_revival_are_rejected(): void
    {
        $creator = $this->user('USER');
        [$recipe, $version] = $this->myRecipe($creator);
        $otherRecipe = Recipe::query()->create(['name' => '別レシピ', 'type' => RecipeType::My, 'owner_user_id' => $creator->id, 'created_by' => $creator->id]);
        $this->actingAs($creator)->postJson("/api/recipes/{$recipe->id}/market-listing", ['recipe_version_id' => RecipeVersion::factory()->create(['recipe_id' => $otherRecipe->id, 'created_by' => $creator->id])->id, 'title' => '不正'], ['Idempotency-Key' => Str::uuid()->toString()])->assertStatus(409);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $creator->id, 'title' => '終了', 'status' => 'ARCHIVED']);
        $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/publish", [], ['Idempotency-Key' => Str::uuid()->toString()])->assertStatus(403);
    }

    public function test_public_response_does_not_expose_token_or_private_listing(): void
    {
        $creator = $this->user('USER');
        $reviewer = $this->user('REVIEWER');
        [$recipe, $version] = $this->myRecipe($creator);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $creator->id, 'title' => '限定', 'status' => 'PRIVATE']);
        $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/submit", ['allergen_declared' => true, 'health_claims_checked' => true, 'rights_confirmed' => true, 'store_use_consent' => true, 'image_rights_confirmed' => true], ['Idempotency-Key' => Str::uuid()->toString()])->assertOk();
        $this->actingAs($reviewer)->postJson("/api/recipe-market/{$listing->id}/review", ['status' => 'APPROVED'], ['Idempotency-Key' => Str::uuid()->toString()])->assertOk();
        $response = $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/publish", ['status' => 'LINK'], ['Idempotency-Key' => Str::uuid()->toString()])->assertOk();
        $response->assertJsonMissingPath('data.link_token_hash');
        $token = $response->json('data.link_token');
        $this->assertIsString($token);
        $this->assertDatabaseMissing('recipe_market_listings', ['id' => $listing->id, 'link_token_hash' => $token]);
        $this->actingAs($creator)->getJson("/api/recipe-market/link/{$token}")->assertOk();
        $this->actingAs($reviewer)->postJson("/api/recipe-market/{$listing->id}/suspend", ['reason' => '確認'], ['Idempotency-Key' => Str::uuid()->toString()])->assertOk();
        $this->actingAs($creator)->getJson("/api/recipe-market/link/{$token}")->assertNotFound();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function myRecipe(User $owner): array
    {
        $recipe = Recipe::query()->create(['name' => 'テストレシピ', 'type' => RecipeType::My, 'owner_user_id' => $owner->id, 'created_by' => $owner->id]);
        $version = RecipeVersion::query()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Draft, 'created_by' => $owner->id]);

        return [$recipe, $version];
    }
}
