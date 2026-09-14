<?php

namespace Tests\Feature;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\Recipe;
use App\Models\RecipeMarketImage;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Ticket029RecipeMarketImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('market-private');
    }

    public function test_creator_can_upload_normalized_listing_image_to_private_storage(): void
    {
        $creator = $this->user('USER');
        $listing = $this->listing($creator, 'DRAFT');

        $response = $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/images", ['image' => UploadedFile::fake()->image('recipe.jpg', 120, 80)], ['Idempotency-Key' => Str::uuid()->toString()]);

        $response->assertOk()->assertJsonPath('data.status', 'READY');
        $image = RecipeMarketImage::query()->firstOrFail();
        $this->assertSame('LISTING', $image->image_role);
        $this->assertSame('image/jpeg', $image->mime);
        Storage::disk('market-private')->assertExists($image->storage_key);
        Storage::disk('market-private')->assertExists($image->thumbnail_storage_key);
        $this->assertStringNotContainsString('recipe.jpg', $image->storage_key);
    }

    public function test_fake_mime_and_unsupported_formats_are_rejected(): void
    {
        $creator = $this->user('USER');
        $listing = $this->listing($creator, 'DRAFT');

        $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/images", ['image' => UploadedFile::fake()->createWithContent('fake.jpg', '<html>not an image</html>')], ['Idempotency-Key' => Str::uuid()->toString()])->assertStatus(409);
        $this->actingAs($creator)->postJson("/api/recipe-market/{$listing->id}/images", ['image' => UploadedFile::fake()->create('vector.svg', 10, 'image/svg+xml')], ['Idempotency-Key' => Str::uuid()->toString()])->assertStatus(409);
        $this->assertDatabaseCount('recipe_market_images', 0);
    }

    public function test_only_ready_public_listing_image_can_issue_signed_url_and_stop_blocks_it(): void
    {
        $creator = $this->user('USER');
        $listing = $this->listing($creator, 'PUBLIC');
        $image = RecipeMarketImage::query()->create($this->imageAttributes($listing, $creator));

        $response = $this->actingAs($creator)->getJson("/api/recipe-market/images/{$image->id}/url");
        $response->assertOk()->assertJsonPath('data.expires_in', 300);
        $this->assertStringContainsString('signature=', $response->json('data.url'));

        $listing->update(['status' => 'SUSPENDED']);
        $this->actingAs($creator)->getJson("/api/recipe-market/images/{$image->id}/url")->assertNotFound();
    }

    public function test_profile_image_is_private_and_public_identifier_is_saved(): void
    {
        $creator = $this->user('USER');

        $response = $this->actingAs($creator)->postJson('/api/me/market-profile/image', ['image' => UploadedFile::fake()->image('avatar.png', 64, 64)], ['Idempotency-Key' => Str::uuid()->toString()]);

        $response->assertOk()->assertJsonPath('data.image_role', 'PROFILE');
        $image = RecipeMarketImage::query()->firstOrFail();
        $this->assertSame($image->public_identifier, $creator->fresh()->marketProfile->icon_identifier);
        Storage::disk('market-private')->assertExists($image->storage_key);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function listing(User $owner, string $status): RecipeMarketListing
    {
        $recipe = Recipe::query()->create(['name' => '画像レシピ', 'type' => RecipeType::My, 'owner_user_id' => $owner->id, 'created_by' => $owner->id]);
        $version = RecipeVersion::query()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Draft, 'created_by' => $owner->id]);

        return RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $owner->id, 'title' => '画像Listing', 'status' => $status]);
    }

    private function imageAttributes(RecipeMarketListing $listing, User $user): array
    {
        return ['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id, 'image_role' => 'LISTING', 'storage_key' => 'market/test.jpg', 'thumbnail_storage_key' => 'market/test-thumb.jpg', 'public_identifier' => (string) Str::uuid(), 'status' => 'READY', 'original_mime' => 'image/jpeg', 'mime' => 'image/jpeg', 'original_size' => 100, 'size' => 100, 'width' => 100, 'height' => 100, 'sha256' => hash('sha256', 'test'), 'sort_order' => 0, 'is_primary' => true, 'uploaded_at' => now(), 'processed_at' => now()];
    }
}
