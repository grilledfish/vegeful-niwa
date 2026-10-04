<?php

namespace Tests\Feature;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeMarketImage;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Ticket041PublicRecipeSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_filter_public_approved_listings_and_response_hides_secrets(): void
    {
        $visible = $this->listing('PUBLIC', '秋のりんごスムージー', '山田キッチン', ['秋', '果物'], 'りんご');
        $this->listing('LINK', '限定りんご', '山田キッチン', ['秋'], 'りんご');
        $this->listing('PRIVATE', '非公開りんご', '山田キッチン', ['秋'], 'りんご');
        $other = $this->listing('PUBLIC', '青菜ジュース', '別の作者', ['野菜'], '小松菜');
        RecipeMarketImage::query()->create($this->imageData($visible, 'READY'));
        RecipeMarketImage::query()->create($this->imageData($visible, 'REJECTED', 1));

        $response = $this->getJson('/api/recipe-market?keyword=%E3%82%8A%E3%82%93%E3%81%94&tag=%E7%A7%8B&ingredient=%E3%82%8A%E3%82%93%E3%81%94&author=%E5%B1%B1%E7%94%B0&sort=newest&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.public_identifier', $visible->public_identifier)
            ->assertJsonPath('data.data.0.tags.0', '果物')
            ->assertJsonPath('data.data.0.tags.1', '秋')
            ->assertJsonCount(1, 'data.data.0.images')
            ->assertJsonMissingPath('data.data.0.owner.email')
            ->assertJsonMissingPath('data.data.0.owner.login_id')
            ->assertJsonMissingPath('data.data.0.images.0.storage_key');

        $this->assertStringNotContainsString($other->public_identifier, $response->getContent());
        $this->getJson("/api/recipe-market/{$visible->public_identifier}")->assertOk()->assertJsonPath('data.recipe_version.items.0.ingredient_name', 'りんご');
        $this->getJson("/api/recipe-market/{$visible->id}")->assertNotFound();
    }

    public function test_publication_guards_and_stable_pagination_exclude_invalid_authors_and_reviews(): void
    {
        $first = $this->listing('PUBLIC', 'A', '作者A', [], '材料A', now()->subDay());
        $second = $this->listing('PUBLIC', 'B', '作者B', [], '材料B', now()->subDay());
        $inactive = $this->listing('PUBLIC', '停止作者', '作者C', [], '材料C');
        $inactive->owner->update(['status' => 'INACTIVE']);
        $unapproved = $this->listing('PUBLIC', '未審査', '作者D', [], '材料D', now(), false);

        $page1 = $this->getJson('/api/recipe-market?per_page=1')->assertOk();
        $page2 = $this->getJson('/api/recipe-market?per_page=1&page=2')->assertOk();
        $this->assertSame($second->public_identifier, $page1->json('data.data.0.public_identifier'));
        $this->assertSame($first->public_identifier, $page2->json('data.data.0.public_identifier'));
        $payload = $page1->getContent().$page2->getContent();
        $this->assertStringNotContainsString($inactive->public_identifier, $payload);
        $this->assertStringNotContainsString($unapproved->public_identifier, $payload);
    }

    private function listing(string $status, string $title, string $author, array $tags, string $ingredientName, $publishedAt = null, bool $approved = true): RecipeMarketListing
    {
        $owner = User::factory()->create(['display_name' => $author, 'email' => Str::uuid().'@example.test']);
        $owner->marketProfile()->create(['display_name' => $author, 'bio' => '公開紹介', 'status' => 'ACTIVE']);
        $recipe = Recipe::query()->create(['name' => $title, 'description' => $title.'の説明', 'type' => RecipeType::My, 'owner_user_id' => $owner->id, 'created_by' => $owner->id]);
        $version = RecipeVersion::query()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'published_at' => now(), 'created_by' => $owner->id]);
        $ingredient = Ingredient::factory()->create(['name' => $ingredientName]);
        $version->items()->create(['ingredient_id' => $ingredient->id, 'quantity' => '1.250', 'sort_order' => 1]);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $owner->id, 'title' => $title, 'description' => $title.'の公開説明', 'status' => $status, 'published_at' => $publishedAt ?? now()]);
        foreach ($tags as $tag) {
            $listing->tags()->create(['tag' => $tag]);
        }
        if ($approved) {
            $listing->reviews()->create(['recipe_version_id' => $version->id, 'applicant_user_id' => $owner->id, 'status' => 'APPROVED', 'submission_no' => 1, 'submitted_at' => now(), 'reviewed_at' => now()]);
        }

        return $listing->fresh(['owner']);
    }

    private function imageData(RecipeMarketListing $listing, string $status, int $sort = 0): array
    {
        return ['recipe_market_listing_id' => $listing->id, 'user_id' => $listing->owner_user_id, 'image_role' => 'LISTING', 'storage_key' => "market/{$sort}.jpg", 'thumbnail_storage_key' => "market/{$sort}-thumb.jpg", 'public_identifier' => (string) Str::uuid(), 'status' => $status, 'original_mime' => 'image/jpeg', 'mime' => 'image/jpeg', 'original_size' => 100, 'size' => 100, 'width' => 100, 'height' => 100, 'sha256' => hash('sha256', (string) $sort), 'sort_order' => $sort, 'is_primary' => $sort === 0, 'uploaded_at' => now(), 'processed_at' => now()];
    }
}
