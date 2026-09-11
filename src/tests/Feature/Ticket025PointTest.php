<?php

namespace Tests\Feature;

use App\Enums\PointTransactionType;
use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\PointTransaction;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\Reward;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PointRewardSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket025PointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PointRewardSeeder::class]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    public function test_confirmed_sale_awards_configured_points_only_once_and_reverse_keeps_ledger(): void
    {
        $operator = $this->user('ADMIN');
        $customer = $this->user('USER');
        $eligible = Product::factory()->create(['point_eligible' => true]);
        $other = Product::factory()->create(['point_eligible' => false]);
        $saleId = $this->actingAs($operator)->postJson('/api/sales', ['sold_at' => '2026-09-12T10:00:00+09:00', 'customer_user_id' => $customer->id])->assertCreated()->json('data.id');
        $this->actingAs($operator)->postJson("/api/sales/{$saleId}/items", ['product_id' => $eligible->id, 'quantity' => '2.000'])->assertCreated();
        $this->actingAs($operator)->postJson("/api/sales/{$saleId}/items", ['product_id' => $other->id, 'quantity' => '3.000'])->assertCreated();
        $this->assertDatabaseCount('point_transactions', 0);
        $this->actingAs($operator)->postJson("/api/sales/{$saleId}/confirm", [], ['Idempotency-Key' => 'ticket025-confirm'])->assertOk();
        $this->actingAs($operator)->postJson("/api/sales/{$saleId}/confirm", [], ['Idempotency-Key' => 'ticket025-confirm'])->assertOk();
        $this->assertDatabaseHas('point_transactions', ['user_id' => $customer->id, 'type' => PointTransactionType::Earn, 'points' => 20, 'reference_id' => $saleId]);
        $this->assertDatabaseCount('point_transactions', 1);
        $this->actingAs($operator)->postJson("/api/sales/{$saleId}/reverse", ['reason' => '返品'], ['Idempotency-Key' => 'ticket025-reverse'])->assertOk();
        $this->assertDatabaseHas('point_transactions', ['type' => PointTransactionType::Reversal, 'points' => -20, 'reversal_of_point_transaction_id' => PointTransaction::query()->where('reference_id', $saleId)->value('id')]);
    }

    public function test_reward_exchange_spends_points_but_recipe_acquisition_does_not(): void
    {
        $user = $this->user('USER');
        $admin = $this->user('ADMIN');
        PointTransaction::query()->create(['user_id' => $user->id, 'type' => PointTransactionType::Bonus, 'points' => 100, 'description' => '活動ボーナス']);
        $reward = Reward::query()->where('reward_code', 'SMOOTHIE_FREE')->firstOrFail();
        $this->actingAs($user)->postJson("/api/rewards/{$reward->id}/redeem")->assertOk();
        $this->assertSame(0, (int) PointTransaction::query()->where('user_id', $user->id)->sum('points'));
        $recipe = Recipe::factory()->create(['type' => RecipeType::My, 'owner_user_id' => $admin->id, 'created_by' => $admin->id]);
        $version = RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'created_by' => $admin->id]);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $admin->id, 'title' => '公開レシピ', 'status' => 'PUBLISHED', 'published_at' => now()]);
        $before = (int) PointTransaction::query()->where('user_id', $user->id)->sum('points');
        $this->actingAs($user)->postJson("/api/recipe-market/{$listing->id}/acquire")->assertOk();
        $this->assertSame($before, (int) PointTransaction::query()->where('user_id', $user->id)->sum('points'));
    }
}
