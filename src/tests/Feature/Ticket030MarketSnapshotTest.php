<?php

namespace Tests\Feature;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Enums\SaleStatus;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeMarketImage;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Ticket030MarketSnapshotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_acquisition_snapshot_is_fixed_and_reacquisition_is_idempotent(): void
    {
        [$creator, $listing, $version, $ingredient] = $this->marketListing();
        $customer = $this->user('USER');
        $creator->marketProfile()->create(['display_name' => '公開作者', 'bio' => '紹介文', 'icon_identifier' => 'icon-v1', 'status' => 'ACTIVE']);
        RecipeMarketImage::query()->create([
            'recipe_market_listing_id' => $listing->id, 'user_id' => $creator->id, 'image_role' => 'LISTING',
            'storage_key' => 'private/display', 'thumbnail_storage_key' => 'private/thumb', 'public_identifier' => 'image-v1',
            'status' => 'READY', 'original_mime' => 'image/jpeg', 'mime' => 'image/jpeg', 'original_size' => 100, 'size' => 100, 'width' => 100, 'height' => 100,
            'sha256' => str_repeat('a', 64), 'sort_order' => 0, 'is_primary' => true, 'uploaded_at' => now(), 'processed_at' => now(),
        ]);

        $response = $this->actingAs($customer)->postJson("/api/recipe-market/{$listing->id}/acquire")->assertOk();
        $snapshot = $response->json('data.market_snapshot');
        $this->assertSame('公開作者', $snapshot['author']['display_name']);
        $this->assertSame('公開候補', $snapshot['listing']['title']);
        $this->assertSame('image-v1', $snapshot['images'][0]['public_identifier']);
        $this->assertSame('1', $snapshot['snapshot_version']);
        $this->assertArrayNotHasKey('storage_key', $snapshot['images'][0]);

        $acquisition = $customer->recipeAcquisitions()->firstOrFail();
        $listing->update(['title' => '変更後タイトル']);
        $creator->marketProfile()->update(['display_name' => '変更後作者']);
        $version->items()->first()->update(['quantity' => '9.000']);
        RecipeMarketImage::query()->where('public_identifier', 'image-v1')->update(['status' => 'REVOKED']);

        $this->actingAs($customer)->postJson("/api/recipe-market/{$listing->id}/acquire")->assertOk()
            ->assertJsonPath('data.id', $acquisition->id)
            ->assertJsonPath('data.market_snapshot.author.display_name', '公開作者')
            ->assertJsonPath('data.market_snapshot.listing.title', '公開候補');
        $this->assertSame('公開作者', $acquisition->fresh()->market_snapshot['author']['display_name']);
        $this->assertSame('0.500', $acquisition->fresh()->market_snapshot['recipe']['items'][0]['quantity']);
    }

    public function test_sale_requires_acquisition_and_persists_snapshot_without_changing_cost_flow(): void
    {
        [$creator, $listing, $version, $ingredient] = $this->marketListing();
        $customer = $this->user('USER');
        $operator = $this->user('ADMIN');
        $creator->marketProfile()->create(['display_name' => '作者', 'bio' => '紹介', 'icon_identifier' => 'icon', 'status' => 'ACTIVE']);

        $product = Product::factory()->create(['selling_price' => '200.00', 'standard_recipe_id' => null]);
        $saleWithoutAcquisition = Sale::factory()->create(['status' => SaleStatus::Draft, 'created_by' => $operator->id, 'customer_user_id' => $customer->id, 'negative_stock_reason' => 'テスト']);
        $this->actingAs($operator)->postJson("/api/sales/{$saleWithoutAcquisition->id}/items", ['product_id' => $product->id, 'quantity' => '1.000', 'recipe_market_listing_id' => $listing->id])->assertStatus(409);

        $this->actingAs($customer)->postJson("/api/recipe-market/{$listing->id}/acquire")->assertOk();
        $sale = Sale::factory()->create(['status' => SaleStatus::Draft, 'created_by' => $operator->id, 'customer_user_id' => $customer->id, 'negative_stock_reason' => 'テスト']);
        $this->actingAs($operator)->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => '1.000', 'recipe_market_listing_id' => $listing->id])->assertCreated();

        $response = $this->actingAs($operator)->postJson("/api/sales/{$sale->id}/confirm", [], ['Idempotency-Key' => Str::uuid()->toString()])->assertOk();
        $this->assertSame('作者', $response->json('data.items.0.market_snapshot.author.display_name'));
        $this->assertSame($listing->id, $response->json('data.items.0.recipe_market_listing_id'));
        $this->assertDatabaseHas('sale_items', ['id' => $sale->items()->firstOrFail()->id, 'recipe_market_listing_id' => $listing->id]);

        $listing->update(['title' => '変更後']);
        $this->actingAs($operator)->postJson("/api/sales/{$sale->id}/reverse", ['reason' => '返品'], ['Idempotency-Key' => Str::uuid()->toString()])->assertOk();
        $this->assertSame(SaleStatus::Cancelled, $sale->fresh()->status);
        $this->assertSame('公開候補', SaleItem::query()->firstOrFail()->market_snapshot['listing']['title']);
        $this->assertSame('200.00', SaleItem::query()->firstOrFail()->amount);
        $this->assertSame($ingredient->id, $version->items()->first()->ingredient_id);
    }

    private function marketListing(): array
    {
        $creator = $this->user('USER');
        $recipe = Recipe::query()->create(['name' => '公開レシピ', 'description' => '説明', 'type' => RecipeType::My, 'owner_user_id' => $creator->id, 'created_by' => $creator->id]);
        $version = RecipeVersion::query()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'created_by' => $creator->id]);
        $ingredient = Ingredient::factory()->create(['name' => 'バナナ']);
        RecipeVersionItem::query()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => '0.500', 'unit' => 'kg', 'sort_order' => 0]);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $creator->id, 'title' => '公開候補', 'description' => '掲載説明', 'status' => 'PUBLISHED', 'published_at' => now()]);

        return [$creator, $listing, $version, $ingredient];
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }
}
