<?php

namespace Tests\Feature;

use App\Enums\CustomerOrderStatus;
use App\Enums\PointTransactionType;
use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\CustomerOrder;
use App\Models\Ingredient;
use App\Models\PickupSlot;
use App\Models\PointTransaction;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\Store;
use App\Models\User;
use App\Services\PurchaseCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecipeMarketForkIncentiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_fork_spends_five_points_and_awards_direct_author_once(): void
    {
        [$listing, $author] = $this->listing();
        $user = User::factory()->create();
        PointTransaction::query()->create(['user_id' => $user->id, 'type' => PointTransactionType::Bonus, 'points' => 8, 'description' => 'test']);

        $key = (string) Str::uuid();
        $response = $this->actingAs($user)->postJson("/api/recipe-market/{$listing->id}/forks", [], ['Idempotency-Key' => $key])->assertCreated();
        $this->actingAs($user)->postJson("/api/recipe-market/{$listing->id}/forks", [], ['Idempotency-Key' => $key])->assertCreated()->assertHeader('Idempotency-Replayed', 'true');

        $response->assertJsonPath('data.points_spent', 5)
            ->assertJsonPath('data.author_points_awarded', 5)
            ->assertJsonPath('data.point_balance', 3)
            ->assertJsonPath('data.owned_count', 1);
        $this->assertDatabaseCount('recipe_forks', 1);
        $this->assertDatabaseHas('point_transactions', ['user_id' => $user->id, 'rule_code' => 'FORK_SPEND', 'points' => -5]);
        $this->assertDatabaseHas('point_transactions', ['user_id' => $author->id, 'rule_code' => 'FORK_INCENTIVE', 'points' => 5]);
        $this->assertDatabaseCount('recipe_vote_events', 0);
    }

    public function test_free_fork_has_no_ledger_and_manual_vote_uses_one_point(): void
    {
        [$listing, $author] = $this->listing();
        $listing->update(['free_at' => now()]);
        $forker = User::factory()->create();
        $voter = User::factory()->create();
        PointTransaction::query()->create(['user_id' => $voter->id, 'type' => PointTransactionType::Bonus, 'points' => 2, 'description' => 'test']);

        $this->actingAs($forker)->postJson("/api/recipe-market/{$listing->id}/forks", [], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()
            ->assertJsonPath('data.points_spent', 0)
            ->assertJsonPath('data.author_points_awarded', 0);
        $response = $this->actingAs($voter)->postJson("/api/recipe-market/{$listing->id}/manual-votes", [], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $response->assertJsonPath('data.points_spent', 1)
            ->assertJsonPath('data.author_points_awarded', 0)
            ->assertJsonPath('data.vote_count', 1)
            ->assertJsonPath('data.favorite', true);
        $this->assertDatabaseHas('point_transactions', ['user_id' => $voter->id, 'rule_code' => 'MANUAL_VOTE_SPEND', 'points' => -1]);
        $this->assertDatabaseMissing('point_transactions', ['user_id' => $author->id, 'rule_code' => 'MANUAL_VOTE_AUTHOR_EARN']);
        $this->assertDatabaseHas('recipe_market_reactions', ['user_id' => $voter->id, 'recipe_market_listing_id' => $listing->id, 'favorite' => true]);
        $this->actingAs($voter)->postJson("/api/recipe-market/{$listing->id}/manual-votes", [], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
    }

    public function test_fork_creates_an_editable_draft_without_changing_the_source_recipe(): void
    {
        [$listing] = $this->listing();
        $user = User::factory()->create();
        PointTransaction::query()->create(['user_id' => $user->id, 'type' => PointTransactionType::Bonus, 'points' => 5, 'description' => 'test']);
        $sourceItem = $listing->recipeVersion->items()->firstOrFail();

        $response = $this->actingAs($user)
            ->postJson("/api/recipe-market/{$listing->id}/forks", [], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()
            ->assertJsonPath('data.new_recipe_version_status', RecipeVersionStatus::Draft->value);

        $newRecipeId = $response->json('data.new_recipe_id');
        $newVersionId = $response->json('data.new_recipe_version_id');
        $forkedItem = RecipeVersionItem::query()->where('recipe_version_id', $newVersionId)->firstOrFail();

        $this->assertDatabaseHas('recipes', ['id' => $newRecipeId, 'owner_user_id' => $user->id, 'type' => RecipeType::My->value]);
        $this->assertDatabaseHas('recipe_versions', ['id' => $newVersionId, 'recipe_id' => $newRecipeId, 'status' => RecipeVersionStatus::Draft->value]);

        $this->actingAs($user)->patchJson("/api/recipes/{$newRecipeId}", [
            'name' => '自分用アレンジ',
            'description' => 'fork後に編集',
        ])->assertOk()->assertJsonPath('data.name', '自分用アレンジ');
        $this->actingAs($user)->patchJson("/api/recipe-version-items/{$forkedItem->id}", [
            'quantity' => '2.500',
        ])->assertOk()->assertJsonPath('data.quantity', '2.500');

        $this->assertDatabaseHas('recipe_version_items', ['id' => $sourceItem->id, 'quantity' => '1.000']);
        $this->assertDatabaseHas('recipe_version_items', ['id' => $forkedItem->id, 'quantity' => '2.500']);
    }

    public function test_second_and_later_completed_orders_each_add_one_vote_without_point_ledger(): void
    {
        [$listing] = $this->listing();
        $user = User::factory()->create();
        $beforeLedgerCount = PointTransaction::query()->count();

        app(PurchaseCompletionService::class)->complete($this->completedOrder($user, $listing));
        $this->assertDatabaseCount('repeat_purchase_votes', 0);
        app(PurchaseCompletionService::class)->complete($this->completedOrder($user, $listing, '3.000'));
        app(PurchaseCompletionService::class)->complete($this->completedOrder($user, $listing));

        $this->assertDatabaseCount('repeat_purchase_votes', 2);
        $this->assertDatabaseCount('recipe_vote_events', 2);
        $this->assertSame($beforeLedgerCount, PointTransaction::query()->count());
    }

    /** @return array{RecipeMarketListing, User} */
    private function listing(): array
    {
        $author = User::factory()->create();
        $recipe = Recipe::query()->create(['name' => '公開レシピ', 'type' => RecipeType::My, 'owner_user_id' => $author->id, 'created_by' => $author->id]);
        $version = RecipeVersion::query()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'published_at' => now(), 'created_by' => $author->id]);
        $ingredient = Ingredient::factory()->create();
        RecipeVersionItem::query()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => '1.000', 'sort_order' => 1]);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $author->id, 'title' => '公開レシピ', 'status' => 'PUBLISHED', 'published_at' => now()]);

        return [$listing, $author];
    }

    private function completedOrder(User $user, RecipeMarketListing $listing, string $quantity = '1.000'): CustomerOrder
    {
        $store = Store::query()->firstOrCreate(['code' => 'MAIN'], ['name' => '本店', 'active' => true]);
        $slotNumber = PickupSlot::query()->count() + 1;
        $slot = PickupSlot::query()->create(['store_id' => $store->id, 'starts_at' => now()->addHours($slotNumber), 'ends_at' => now()->addHours($slotNumber + 1), 'capacity' => 20, 'reserved_count' => 0, 'active' => true]);
        $product = Product::factory()->create();
        $order = CustomerOrder::query()->create([
            'order_no' => 'CO-'.Str::upper(Str::random(16)),
            'user_id' => $user->id,
            'store_id' => $store->id,
            'pickup_slot_id' => $slot->id,
            'status' => CustomerOrderStatus::Completed,
            'pickup_at' => now(),
            'payment_expires_at' => now(),
            'subtotal' => '100.00',
            'tax_amount' => '8.00',
            'total_amount' => '108.00',
            'version' => 1,
            'completed_at' => now(),
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'recipe_version_id' => $listing->recipe_version_id,
            'recipe_market_listing_id' => $listing->id,
            'quantity' => $quantity,
            'unit_price' => '108.00',
            'amount' => '108.00',
            'cost_amount' => '50.00',
            'gross_profit' => '58.00',
            'tax_rate' => '0.0800',
            'product_snapshot_json' => [],
            'recipe_snapshot_json' => [],
            'material_snapshot_json' => [],
            'allergen_snapshot_json' => [],
        ]);

        return $order->load(['items', 'user']);
    }
}
