<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\PointTransactionType;
use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\PointTransaction;
use App\Models\Recipe;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecipeForkService
{
    public function __construct(
        private readonly RecipeMarketService $market,
        private readonly PointService $points,
        private readonly AuditLogService $audit,
    ) {}

    /** @return array<string, mixed> */
    public function quote(RecipeMarketListing $listing, User $actor): array
    {
        $listing = $this->eligibleListing($listing, $actor);
        $cost = $listing->free_at === null ? 5 : 0;

        return [
            'source_recipe_id' => $listing->recipe_id,
            'source_version' => $listing->recipeVersion->version_no,
            'fork_cost' => $cost,
            'incentive_points' => $cost,
            'beneficiary_author_id' => $listing->owner_user_id,
            'beneficiary_display_name' => $listing->owner?->marketProfile?->display_name ?? $listing->owner?->display_name,
            'free' => $cost === 0,
        ];
    }

    /** @return array<string, mixed> */
    public function fork(RecipeMarketListing $listing, User $actor): array
    {
        return DB::transaction(function () use ($listing, $actor): array {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $listing = RecipeMarketListing::query()->with(['recipeVersion.items', 'owner.marketProfile'])->lockForUpdate()->findOrFail($listing->id);
            $listing = $this->eligibleListing($listing, $actor);

            $ownedCount = Recipe::query()->where('type', RecipeType::My)->where('owner_user_id', $actor->id)->lockForUpdate()->count();
            if ($ownedCount >= 5) {
                throw ValidationException::withMessages(['recipes' => '保有レシピは5件までです。']);
            }

            $cost = $listing->free_at === null ? 5 : 0;
            if ($cost > 0 && $this->points->balance($actor) < $cost) {
                throw ValidationException::withMessages(['points' => 'forkに必要なポイントが不足しています。']);
            }

            $operationId = (string) Str::uuid();
            $recipe = Recipe::query()->create([
                'name' => $listing->recipe->name,
                'description' => $listing->recipe->description,
                'type' => RecipeType::My,
                'owner_user_id' => $actor->id,
                'created_by' => $actor->id,
            ]);
            $version = RecipeVersion::query()->create([
                'recipe_id' => $recipe->id,
                'version_no' => 1,
                'status' => RecipeVersionStatus::Draft,
                'note' => '公開レシピからfork',
                'created_by' => $actor->id,
            ]);
            foreach ($listing->recipeVersion->items as $item) {
                $version->items()->create([
                    'ingredient_id' => $item->ingredient_id,
                    'quantity' => $item->quantity,
                    'sort_order' => $item->sort_order,
                ]);
            }

            $forkId = DB::table('recipe_forks')->insertGetId([
                'operation_id' => $operationId,
                'user_id' => $actor->id,
                'source_listing_id' => $listing->id,
                'source_recipe_id' => $listing->recipe_id,
                'source_recipe_version_id' => $listing->recipe_version_id,
                'new_recipe_id' => $recipe->id,
                'beneficiary_author_id' => $listing->owner_user_id,
                'points_spent' => $cost,
                'author_points_awarded' => $cost,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($cost > 0) {
                PointTransaction::query()->create([
                    'user_id' => $actor->id,
                    'type' => PointTransactionType::Spend,
                    'points' => -$cost,
                    'reference_type' => 'RecipeFork',
                    'reference_id' => $forkId,
                    'description' => 'レシピfork',
                    'rule_code' => 'FORK_SPEND',
                    'rule_version' => '2026-10-15',
                    'operation_id' => $operationId,
                    'ledger_role' => 'FORK_SPEND',
                    'metadata' => ['source_listing_id' => $listing->id],
                ]);
                PointTransaction::query()->create([
                    'user_id' => $listing->owner_user_id,
                    'type' => PointTransactionType::Earn,
                    'points' => $cost,
                    'reference_type' => 'RecipeFork',
                    'reference_id' => $forkId,
                    'description' => 'レシピfork作者インセンティブ',
                    'rule_code' => 'FORK_INCENTIVE',
                    'rule_version' => '2026-10-15',
                    'operation_id' => $operationId,
                    'ledger_role' => 'FORK_INCENTIVE',
                    'metadata' => ['source_listing_id' => $listing->id, 'fork_user_id' => $actor->id],
                ]);
            }

            $this->audit->record(AuditAction::RecipeFork, 'RECIPE_FORK', $forkId, [], [
                'source_listing_id' => $listing->id,
                'new_recipe_id' => $recipe->id,
                'points_spent' => $cost,
                'author_points_awarded' => $cost,
            ], ['operation_id' => $operationId], $actor);

            return [
                'fork_id' => $forkId,
                'new_recipe_id' => $recipe->id,
                'new_recipe_version_id' => $version->id,
                'new_recipe_version_status' => $version->status->value,
                'points_spent' => $cost,
                'author_points_awarded' => $cost,
                'beneficiary_author_id' => $listing->owner_user_id,
                'point_balance' => $this->points->balance($actor),
                'owned_count' => $ownedCount + 1,
            ];
        });
    }

    private function eligibleListing(RecipeMarketListing $listing, User $actor): RecipeMarketListing
    {
        if ($actor->status->value !== 'ACTIVE' || $listing->owner_user_id === $actor->id || ! $this->market->publicQuery()->whereKey($listing->id)->exists()) {
            throw ValidationException::withMessages(['listing' => 'この公開レシピはforkできません。']);
        }

        return $listing->loadMissing(['recipe', 'recipeVersion.items', 'owner.marketProfile']);
    }
}
