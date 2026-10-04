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
use Tests\TestCase;

class Ticket043RecipeMarketCommentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_owner_can_edit_with_history_and_hide_while_others_cannot(): void
    {
        $listing = $this->listing();
        $author = User::factory()->create();
        $other = User::factory()->create();
        $comment = $this->actingAs($author)->postJson("/api/recipe-market/{$listing->id}/comments", ['body' => '最初'])->assertOk()->json('data');
        $this->actingAs($other)->putJson("/api/recipe-market/comments/{$comment['id']}", ['body' => '不正'])->assertForbidden();
        $this->actingAs($author)->putJson("/api/recipe-market/comments/{$comment['id']}", ['body' => '更新'])->assertOk();
        $this->assertDatabaseHas('recipe_market_comment_edits', ['recipe_market_comment_id' => $comment['id'], 'previous_body' => '最初']);
        $this->actingAs($author)->deleteJson("/api/recipe-market/comments/{$comment['id']}")->assertOk();
        $this->getJson("/api/recipe-market/{$listing->public_identifier}")->assertJsonCount(0, 'data.comments')->assertJsonMissing(['body' => '更新']);
    }

    public function test_duplicate_report_is_rejected_and_moderation_keeps_history_and_audit(): void
    {
        $listing = $this->listing();
        $author = User::factory()->create();
        $reporter = User::factory()->create();
        $admin = $this->user('ADMIN');
        $id = $this->actingAs($author)->postJson("/api/recipe-market/{$listing->id}/comments", ['body' => 'カード番号の記載'])->json('data.id');
        $report = $this->actingAs($reporter)->postJson("/api/recipe-market/comments/{$id}/reports", ['category' => 'CARD', 'description' => '機密情報'])->assertOk()->json('data');
        $this->actingAs($reporter)->postJson("/api/recipe-market/comments/{$id}/reports", ['category' => 'CARD', 'description' => '再送'])->assertUnprocessable();
        $this->actingAs($admin)->postJson("/api/recipe-market/comments/{$id}/moderate", ['reason' => 'カード情報'])->assertOk();
        $this->actingAs($admin)->postJson("/api/recipe-market/comment-reports/{$report['id']}/resolve", ['status' => 'RESOLVED', 'reason' => '非表示対応'])->assertOk();
        $this->assertDatabaseHas('recipe_market_comment_report_actions', ['recipe_market_comment_report_id' => $report['id'], 'to_status' => 'RESOLVED']);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'RECIPE_MARKET_COMMENT']);
    }

    public function test_non_public_listing_and_inactive_user_cannot_post(): void
    {
        $listing = $this->listing();
        $user = User::factory()->create();
        $listing->update(['status' => 'SUSPENDED']);
        $this->actingAs($user)->postJson("/api/recipe-market/{$listing->id}/comments", ['body' => '停止中'])->assertUnprocessable();
        $listing->update(['status' => 'PUBLIC']);
        $user->update(['status' => 'INACTIVE']);
        $this->actingAs($user)->postJson("/api/recipe-market/{$listing->id}/comments", ['body' => '無効'])->assertUnprocessable();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function listing(): RecipeMarketListing
    {
        $owner = User::factory()->create();
        $owner->marketProfile()->create(['display_name' => '作者', 'status' => 'ACTIVE']);
        $recipe = Recipe::query()->create(['name' => '公開', 'type' => RecipeType::My, 'owner_user_id' => $owner->id, 'created_by' => $owner->id]);
        $version = RecipeVersion::query()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'created_by' => $owner->id]);
        $listing = RecipeMarketListing::query()->create(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'owner_user_id' => $owner->id, 'title' => '公開', 'status' => 'PUBLIC', 'published_at' => now()]);
        $listing->reviews()->create(['recipe_version_id' => $version->id, 'applicant_user_id' => $owner->id, 'status' => 'APPROVED', 'submission_no' => 1, 'submitted_at' => now()]);

        return $listing;
    }
}
