<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_update_private_account_information(): void
    {
        $user = User::factory()->create(['email' => 'before@example.test']);

        $this->actingAs($user)->getJson('/api/me/account-profile')
            ->assertOk()
            ->assertJsonPath('data.email', 'before@example.test')
            ->assertJsonPath('data.full_name', null);

        $response = $this->actingAs($user)->putJson('/api/me/account-profile', [
            'email' => 'after@example.test',
            'full_name' => '丹羽 みどり',
            'birth_date' => '1990-10-15',
            'gender' => 'PREFER_NOT_TO_SAY',
            'postal_code' => '030-0801',
            'prefecture' => '青森県',
            'city' => '青森市',
            'address_line' => '新町1-1-1',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.email', 'after@example.test')
            ->assertJsonPath('data.full_name', '丹羽 みどり')
            ->assertJsonPath('data.birth_date', '1990-10-15')
            ->assertJsonPath('data.gender', 'PREFER_NOT_TO_SAY')
            ->assertJsonPath('data.prefecture', '青森県');
        $this->assertIsInt($response->json('data.age'));
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'after@example.test']);
        $this->assertDatabaseHas('user_account_profiles', [
            'user_id' => $user->id,
            'full_name' => '丹羽 みどり',
            'postal_code' => '030-0801',
            'city' => '青森市',
        ]);
    }

    public function test_private_account_information_is_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/me/account-profile', [
            'email' => 'invalid',
            'full_name' => '',
            'birth_date' => '2030-01-01',
            'gender' => 'UNSUPPORTED',
            'postal_code' => '12',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('user_account_profiles', 0);
    }

    public function test_account_information_requires_authentication(): void
    {
        $this->getJson('/api/me/account-profile')->assertUnauthorized();
        $this->putJson('/api/me/account-profile', [])->assertUnauthorized();
    }
}
