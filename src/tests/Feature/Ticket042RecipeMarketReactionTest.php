<?php

namespace Tests\Feature;

use App\Enums\PointTransactionType;
use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\PointTransaction;
use App\Models\Recipe;
use App\Models\RecipeMarketListing;
use App\Models\RecipeMarketReaction;
use App\Models\RecipeVersion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Ticket042RecipeMarketReactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_favorite_and_rating_are_independent_idempotent_and_aggregated_as_decimal(): void
    {
        $listing = $this->listing();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $snapshot = $this->actingAs($first)->postJson("/api/recipe-market/{$listing->id}/acquire")->assertOk()->json('data.market_snapshot');
        $this->purchase($listing, $first);
        $this->purchase($listing, $second);

        $favoriteKey = (string) Str::uuid();
        $this->actingAs($first)->putJson("/api/recipe-market/{$listing->id}/favorite", ['enabled' => true], ['Idempotency-Key' => $favoriteKey])->assertOk();
        $this->actingAs($first)->putJson("/api/recipe-market/{$listing->id}/favorite", ['enabled' => true], ['Idempotency-Key' => $favoriteKey])->assertOk()->assertHeader('Idempotency-Replayed', 'true');
        $this->actingAs($first)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 4], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->actingAs($second)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 5], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();

        $this->assertDatabaseCount('recipe_market_reactions', 2);
        $this->assertDatabaseHas('recipe_market_reactions', ['recipe_market_listing_id' => $listing->id, 'user_id' => $first->id, 'favorite' => true, 'rating' => 4, 'rating_status' => 'ACTIVE']);
        $this->getJson("/api/recipe-market/{$listing->public_identifier}")->assertOk()
            ->assertJsonPath('data.rating.average', '4.50')->assertJsonPath('data.rating.count', 2)
            ->assertJsonPath('data.rating.distribution.4', 1)->assertJsonPath('data.rating.distribution.5', 1);

        $this->actingAs($first)->deleteJson("/api/recipe-market/{$listing->id}/rating", [], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->actingAs($first)->getJson('/api/my/recipe-market-reactions')->assertOk()->assertJsonPath('data.data.0.favorite', true);
        $this->getJson("/api/recipe-market/{$listing->public_identifier}")->assertJsonPath('data.rating.average', '5.00')->assertJsonPath('data.rating.count', 1);
        $this->assertSame($snapshot, $first->recipeAcquisitions()->firstOrFail()->market_snapshot);
    }

    public function test_rating_requires_confirmed_fork_credit_debit_but_favorite_does_not(): void
    {
        $listing = $this->listing();
        $user = User::factory()->create();

        $this->actingAs($user)->putJson("/api/recipe-market/{$listing->id}/favorite", ['enabled' => true], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->actingAs($user)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 4], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rating');
        $this->assertDatabaseMissing('recipe_market_reactions', ['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id, 'rating_status' => 'ACTIVE']);

        $this->actingAs($user)->postJson("/api/recipe-market/{$listing->id}/acquire")->assertOk();
        $this->actingAs($user)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 4], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rating');
        $this->actingAs($user)->getJson("/api/recipe-market/{$listing->public_identifier}")->assertJsonPath('data.is_acquired', false);

        $this->purchase($listing, $user);
        $this->actingAs($user)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 4], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->actingAs($user)->getJson("/api/recipe-market/{$listing->public_identifier}")->assertJsonPath('data.is_acquired', true);
    }

    public function test_invalid_self_and_unavailable_target_operations_are_rejected_and_unique_is_database_backed(): void
    {
        $listing = $this->listing();
        $user = User::factory()->create();

        $this->actingAs($listing->owner)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 5], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
        $this->actingAs($user)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 0], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
        $listing->update(['status' => 'SUSPENDED']);
        $this->actingAs($user)->putJson("/api/recipe-market/{$listing->id}/favorite", ['enabled' => true], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();

        $listing->update(['status' => 'PUBLIC']);
        RecipeMarketReaction::query()->create(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id]);
        $this->expectException(QueryException::class);
        RecipeMarketReaction::query()->create(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id]);
    }

    public function test_rating_sort_is_stable_and_uses_active_ratings_only(): void
    {
        $lower = $this->listing('低評価', now()->subDay());
        $higher = $this->listing('高評価', now()->subDays(2));
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        RecipeMarketReaction::query()->create(['recipe_market_listing_id' => $lower->id, 'user_id' => $userA->id, 'rating' => 2, 'rating_status' => 'ACTIVE']);
        RecipeMarketReaction::query()->create(['recipe_market_listing_id' => $higher->id, 'user_id' => $userB->id, 'rating' => 5, 'rating_status' => 'ACTIVE']);

        $this->getJson('/api/recipe-market?sort=rating')->assertOk()->assertJsonPath('data.data.0.public_identifier', $higher->public_identifier);
    }

    private function listing(string $title = '公開レシピ', $publishedAt = null): RecipeMarketListing
    {
        $owner = User::factory()->create();
        $owner->marketProfile()->create(['display_name' => '作者'.$owner->id, 'status' => 'ACTIVE']);
        $recipe = Recipe::query()->create(['name' => $title, 'type' => RecipeType::My, 'owner_user_id' => $owner->id, 'created_by' => $owner->id]);
        $version = RecipeVersion::query()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'published_at' => now(), 'created_by' => $owner->id]);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $owner->id, 'title' => $title, 'status' => 'PUBLIC', 'published_at' => $publishedAt ?? now()]);
        $listing->reviews()->create(['recipe_version_id' => $version->id, 'applicant_user_id' => $owner->id, 'status' => 'APPROVED', 'submission_no' => 1, 'submitted_at' => now(), 'reviewed_at' => now()]);

        return $listing->fresh(['owner']);
    }

    private function purchase(RecipeMarketListing $listing, User $user): void
    {
        PointTransaction::query()->create([
            'user_id' => $user->id,
            'type' => PointTransactionType::Bonus,
            'points' => 5,
            'description' => '評価テスト用クレジット',
        ]);
        $this->actingAs($user)
            ->postJson("/api/recipe-market/{$listing->id}/forks", [], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()
            ->assertJsonPath('data.points_spent', 5);
    }
}
