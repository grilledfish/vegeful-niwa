<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecipeMarketProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_read_market_profile(): void
    {
        $user = User::factory()->create(['email' => 'private@example.test']);

        $this->actingAs($user)->getJson('/api/me/market-profile')
            ->assertOk()
            ->assertJsonPath('data', null);

        $response = $this->actingAs($user)->putJson('/api/me/market-profile', [
            'display_name' => 'にわ みどり',
            'bio' => '旬の野菜レシピを紹介します。',
        ], ['Idempotency-Key' => Str::uuid()->toString()]);

        $response->assertOk()
            ->assertJsonPath('data.display_name', 'にわ みどり')
            ->assertJsonPath('data.bio', '旬の野菜レシピを紹介します。')
            ->assertJsonPath('data.status', 'ACTIVE')
            ->assertJsonMissing(['email' => 'private@example.test'])
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.id');

        $this->assertDatabaseHas('recipe_market_profiles', [
            'user_id' => $user->id,
            'display_name' => 'にわ みどり',
            'bio' => '旬の野菜レシピを紹介します。',
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($user)->getJson('/api/me/market-profile')
            ->assertOk()
            ->assertJsonPath('data.display_name', 'にわ みどり');
    }

    public function test_display_name_is_required(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/me/market-profile', [
            'display_name' => '',
        ], ['Idempotency-Key' => Str::uuid()->toString()])
            ->assertUnprocessable();

        $this->assertDatabaseCount('recipe_market_profiles', 0);
    }
}
