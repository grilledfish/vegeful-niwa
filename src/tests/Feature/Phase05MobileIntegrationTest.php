<?php

namespace Tests\Feature;

use App\Enums\CustomerOrderStatus;
use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Enums\StockMovementType;
use App\Models\CustomerOrder;
use App\Models\Ingredient;
use App\Models\PickupSlot;
use App\Models\PointTransaction;
use App\Models\Product;
use App\Models\ProductRecipeOffering;
use App\Models\Recipe;
use App\Models\RecipeAcquisition;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\PointRewardSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase05MobileIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PointRewardSeeder::class]);
    }

    public function test_mobile_token_is_device_scoped_expires_and_logout_revokes_only_current_token(): void
    {
        $user = $this->user('USER');
        $this->postJson('/api/v1/mobile/auth/login', ['login_id' => $user->login_id, 'password' => 'wrong', 'device_name' => 'iPhone'])->assertUnauthorized();
        $login = $this->postJson('/api/v1/mobile/auth/login', ['login_id' => $user->login_id, 'password' => 'password', 'device_name' => 'iPhone'])->assertOk();
        $token = $login->json('data.token');
        $login->assertJsonPath('data.token_type', 'Bearer')->assertJsonPath('data.user.id', (string) $user->id);
        $this->assertNotNull($user->tokens()->firstOrFail()->expires_at);
        $this->withToken($token)->getJson('/api/v1/mobile/auth/me')->assertOk()->assertJsonPath('data.user.login_id', $user->login_id);
        $this->withToken($token)->postJson('/api/v1/mobile/auth/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/mobile/auth/me')->assertUnauthorized();
    }

    public function test_offering_order_snapshots_acceptance_and_completion_points_are_once_only(): void
    {
        [$customer, $operator, $slot, $offering, $ingredient, $listing] = $this->fixture();
        $token = $customer->createToken('test', ['mobile'], now()->addDays(30))->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/mobile/catalog?store_id='.$slot->store_id)->assertOk()->assertJsonPath('data.0.id', (string) $offering->id);
        $response = $this->withToken($token)->postJson('/api/v1/mobile/orders', ['store_id' => $slot->store_id, 'pickup_slot_id' => $slot->id, 'items' => [['offering_id' => $offering->id, 'quantity' => '1.000']]], ['Idempotency-Key' => 'mobile-order'])->assertCreated();
        $orderId = $response->json('data.id');
        $response->assertJsonPath('data.items.0.market_snapshot.listing.id', $listing->id);
        $response->assertJsonMissingPath('data.items.0.cost_amount')->assertJsonMissingPath('data.items.0.gross_profit')->assertJsonPath('data.id', (string) $orderId);
        $this->assertDatabaseCount('stock_movements', 0);

        $order = CustomerOrder::query()->findOrFail($orderId);
        $order->update(['status' => CustomerOrderStatus::Paid]);
        $this->actingAs($operator)->postJson("/api/customer-orders/$orderId/accept", [], ['Idempotency-Key' => 'accept-empty'])->assertUnprocessable();
        $this->assertDatabaseCount('sales', 0);
        StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => StockMovementType::OtherIn, 'quantity' => '100.000', 'unit_cost' => '1.0000', 'reference_type' => 'TEST', 'reference_id' => 1, 'occurred_at' => now(), 'business_date' => now()->toDateString(), 'created_by' => $operator->id, 'created_at' => now()]);
        $this->actingAs($operator)->postJson("/api/customer-orders/$orderId/accept", [], ['Idempotency-Key' => 'accept-stock'])->assertOk();
        $this->assertDatabaseCount('point_transactions', 0);
        foreach ([['PREPARING', 2], ['READY', 3], ['COMPLETED', 4]] as [$status, $version]) {
            $this->actingAs($operator)->postJson("/api/customer-orders/$orderId/status", ['status' => $status, 'version' => $version], ['Idempotency-Key' => "status-$status"])->assertOk();
        }
        $this->assertDatabaseCount('point_transactions', 1);
        $this->assertSame(1, PointTransaction::query()->sum('points'));
    }

    public function test_legacy_vote_is_retired_without_side_effects(): void
    {
        [$voter, , , , , $listing] = $this->fixture();
        PointTransaction::query()->create(['user_id' => $voter->id, 'type' => 'BONUS', 'points' => 3, 'description' => 'test']);
        $token = $voter->createToken('test', ['mobile'], now()->addDays(30))->plainTextToken;
        $headers = ['Idempotency-Key' => 'vote-one'];
        $this->withToken($token)->postJson("/api/v1/mobile/recipe-market/{$listing->public_identifier}/votes", [], $headers)->assertGone()->assertJsonPath('code', 'LEGACY_VOTING_RETIRED');
        $this->withToken($token)->postJson("/api/v1/mobile/recipe-market/{$listing->public_identifier}/votes", [], $headers)->assertGone()->assertJsonPath('code', 'LEGACY_VOTING_RETIRED');
        $this->assertFalse(Schema::hasTable('recipe_votes'));
        $this->assertSame(3, PointTransaction::query()->where('user_id', $voter->id)->sum('points'));
    }

    private function fixture(): array
    {
        $customer = $this->user('USER');
        $operator = $this->user('OWNER');
        $author = $this->user('USER');
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '1.0000']);
        $recipe = Recipe::factory()->create(['type' => RecipeType::My, 'owner_user_id' => $author->id, 'created_by' => $author->id]);
        $version = RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'status' => RecipeVersionStatus::Active, 'created_by' => $author->id]);
        RecipeVersionItem::query()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => '10.000']);
        $product = Product::factory()->create(['selling_price' => '648.00', 'point_eligible' => true]);
        $store = Store::query()->create(['code' => Str::random(8), 'name' => '本店', 'active' => true]);
        $slot = PickupSlot::query()->create(['store_id' => $store->id, 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2), 'capacity' => 5, 'active' => true]);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $author->id, 'title' => '公開レシピ', 'public_identifier' => (string) Str::uuid(), 'status' => 'PUBLIC', 'legacy_public' => true, 'published_at' => now()]);
        $offering = ProductRecipeOffering::query()->create(['store_id' => $store->id, 'product_id' => $product->id, 'recipe_market_listing_id' => $listing->id, 'recipe_version_id' => $version->id, 'active' => true]);
        RecipeAcquisition::query()->create(['user_id' => $customer->id, 'recipe_market_listing_id' => $listing->id, 'recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'acquired_at' => now()]);

        return [$customer, $operator, $slot, $offering, $ingredient, $listing];
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }
}
