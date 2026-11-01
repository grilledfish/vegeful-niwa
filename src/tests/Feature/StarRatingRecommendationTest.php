<?php

namespace Tests\Feature;

use App\Enums\PointTransactionType;
use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\PointTransaction;
use App\Models\Recipe;
use App\Models\RecipeMarketInteraction;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StarRatingRecommendationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_first_rating_spends_once_awards_author_at_threshold_and_cancel_does_not_refund(): void
    {
        [$listing, $author] = $this->listing('星レシピ');
        $user = $this->user();
        $this->grant($user, 1);

        $this->actingAs($user)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 2], ['Idempotency-Key' => 'rating-first'])
            ->assertOk()->assertJsonPath('points_spent', 1)->assertJsonPath('author_points_awarded', 0)->assertJsonPath('point_balance', 0);
        $this->actingAs($user)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 3], ['Idempotency-Key' => 'rating-threshold'])
            ->assertOk()->assertJsonPath('points_spent', 0)->assertJsonPath('author_points_awarded', 1);
        $this->actingAs($user)->deleteJson("/api/recipe-market/{$listing->id}/rating", [], ['Idempotency-Key' => 'rating-cancel'])
            ->assertOk()->assertJsonPath('my_rating', null)->assertJsonPath('point_balance', 0);
        $this->assertSame(1, PointTransaction::query()->where('rule_code', 'STAR_RATING_SPEND')->count());
        $this->assertSame(1, PointTransaction::query()->where('rule_code', 'STAR_RATING_AUTHOR_EARN')->where('user_id', $author->id)->count());
    }

    public function test_zero_balance_rejects_first_rating_and_legacy_vote_is_gone(): void
    {
        [$listing] = $this->listing('残高試験');
        $user = $this->user();
        $this->actingAs($user)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 5], ['Idempotency-Key' => 'no-balance'])->assertUnprocessable();
        $this->actingAs($user)->postJson("/api/v1/mobile/recipe-market/{$listing->public_identifier}/votes", [], ['Idempotency-Key' => 'legacy'])->assertGone()->assertJsonPath('code', 'LEGACY_VOTING_RETIRED');
        $this->assertDatabaseCount('recipe_market_interactions', 0);
    }

    public function test_rankings_use_average_count_and_limit_and_recommendations_exclude_rated_and_owned(): void
    {
        $user = $this->user();
        for ($i = 1; $i <= 22; $i++) {
            [$listing] = $this->listing("レシピ{$i}");
            $rater = $this->user();
            RecipeMarketInteraction::query()->create(['recipe_market_listing_id' => $listing->id, 'user_id' => $rater->id, 'rating' => $i === 22 ? 5 : 4, 'status' => 'VISIBLE']);
        }
        [$owned] = $this->listing('自作', $user);
        RecipeMarketInteraction::query()->create(['recipe_market_listing_id' => $owned->id, 'user_id' => $this->user()->id, 'rating' => 5, 'status' => 'VISIBLE']);

        $this->getJson('/api/recipe-market/rankings?period=all_time')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('data.0.average', '5.00');
        $response = $this->actingAs($user)->getJson('/api/my/recipe-recommendations')->assertOk();
        $this->assertNotContains((string) $owned->public_identifier, collect($response->json('data'))->pluck('public_identifier')->all());
    }

    private function listing(string $title, ?User $owner = null): array
    {
        $owner ??= $this->user();
        $recipe = Recipe::query()->create(['name' => $title, 'type' => RecipeType::My, 'owner_user_id' => $owner->id, 'created_by' => $owner->id]);
        $version = RecipeVersion::query()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'created_by' => $owner->id]);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $owner->id, 'title' => $title, 'public_identifier' => Str::uuid(), 'status' => 'PUBLIC', 'legacy_public' => true, 'published_at' => now()]);

        return [$listing, $owner];
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', 'USER')->firstOrFail());

        return $user;
    }

    private function grant(User $user, int $points): void
    {
        PointTransaction::query()->create(['user_id' => $user->id, 'type' => PointTransactionType::Earn, 'points' => $points, 'reference_type' => 'TestGrant', 'reference_id' => $user->id, 'description' => 'test', 'rule_code' => 'TEST_GRANT']);
    }
}
