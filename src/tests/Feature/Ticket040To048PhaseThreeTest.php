<?php

namespace Tests\Feature;

use App\Enums\PointTransactionType;
use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\DailyProductDemand;
use App\Models\DemandForecastRule;
use App\Models\PointTransaction;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Ticket040To048PhaseThreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_public_search_rating_favorite_and_comment_boundaries(): void
    {
        $owner = $this->user('USER');
        $visitor = $this->user('USER');
        PointTransaction::query()->create(['user_id' => $visitor->id, 'type' => PointTransactionType::Earn, 'points' => 1, 'reference_type' => 'TestGrant', 'reference_id' => $visitor->id, 'description' => 'test', 'rule_code' => 'TEST_GRANT']);
        $recipe = Recipe::query()->create(['name' => '青菜スープ', 'type' => RecipeType::My, 'owner_user_id' => $owner->id, 'created_by' => $owner->id]);
        $version = RecipeVersion::query()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'created_by' => $owner->id]);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $owner->id, 'title' => '青菜スープ', 'public_identifier' => Str::uuid(), 'tags' => ['野菜'], 'status' => 'PUBLIC', 'legacy_public' => true, 'published_at' => now()]);

        $this->getJson('/api/public/recipe-market?keyword=青菜')->assertOk()->assertJsonPath('data.0.public_identifier', (string) $listing->public_identifier);
        $this->actingAs($visitor)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 5], ['Idempotency-Key' => 'phase-three-rating'])->assertOk();
        $this->actingAs($visitor)->putJson("/api/recipe-market/{$listing->id}/favorite", ['favorite' => true])->assertOk();
        $this->actingAs($visitor)->postJson("/api/recipe-market/{$listing->id}/comments", ['body' => '作りやすいです'])->assertCreated();
        $this->actingAs($owner)->putJson("/api/recipe-market/{$listing->id}/rating", ['rating' => 5], ['Idempotency-Key' => 'phase-three-owner-rating'])->assertUnprocessable();
    }

    public function test_factor_forecast_fallback_and_actual_evaluation_are_versioned(): void
    {
        $user = $this->user('BUYER');
        $store = Store::query()->create(['code' => 'S03', 'name' => '第三店', 'active' => true]);
        $product = Product::factory()->create();
        $this->actingAs($user)->postJson('/api/demand-factors', ['store_id' => $store->id, 'business_date' => '2026-10-20', 'data_type' => 'FORECAST', 'weather_code' => 'RAIN', 'promotion' => false])->assertCreated();
        $rule = DemandForecastRule::query()->create(['version' => 'v1', 'reference_weeks' => 8, 'minimum_samples' => 3, 'coefficients' => ['weather:RAIN' => '1.2000'], 'active' => true, 'created_by' => $user->id]);
        $run = $this->actingAs($user)->postJson('/api/demand-forecast-runs', ['store_id' => $store->id, 'target_date' => '2026-10-20', 'rule_id' => $rule->id, 'fallbacks' => [$product->id => '10.000']])->assertCreated()->json();
        $this->assertSame('12.000', $run['items'][0]['forecast_quantity']);
        DailyProductDemand::query()->create(['store_id' => $store->id, 'product_id' => $product->id, 'business_date' => '2026-10-20', 'sold_quantity' => '9.000', 'day_status' => 'OBSERVED', 'aggregated_at' => now()]);
        $this->actingAs($user)->postJson("/api/demand-forecast-runs/{$run['id']}/evaluate")->assertCreated()->assertJsonPath('data.0.absolute_error', '3.000');
        $this->actingAs($user)->postJson("/api/demand-forecast-runs/{$run['id']}/evaluate")->assertCreated()->assertJsonPath('data.0.revision_no', 2);
    }

    public function test_forecast_management_requires_authorized_role(): void
    {
        $this->actingAs($this->user('USER'))->getJson('/api/demand-forecast-runs')->assertForbidden();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }
}
