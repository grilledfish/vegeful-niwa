<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\PointTransactionType;
use App\Models\PointTransaction;
use App\Models\RecipeMarketListing;
use App\Models\RecipeMarketReaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecipeVoteService
{
    public function __construct(
        private readonly RecipeMarketService $market,
        private readonly PointService $points,
        private readonly AuditLogService $audit,
    ) {}

    /** @return array<string, mixed> */
    public function manualVote(RecipeMarketListing $listing, User $actor): array
    {
        return DB::transaction(function () use ($listing, $actor): array {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $listing = RecipeMarketListing::query()->with('owner')->lockForUpdate()->findOrFail($listing->id);
            if ($actor->status->value !== 'ACTIVE' || $listing->owner_user_id === $actor->id || ! $this->market->publicQuery()->whereKey($listing->id)->exists()) {
                throw ValidationException::withMessages(['listing' => 'この公開レシピには投票できません。']);
            }
            if (DB::table('manual_votes')->where('user_id', $actor->id)->where('recipe_market_listing_id', $listing->id)->exists()) {
                throw ValidationException::withMessages(['vote' => 'このレシピには投票済みです。']);
            }
            if ($this->points->balance($actor) < 1) {
                throw ValidationException::withMessages(['points' => '投票に必要なポイントが不足しています。']);
            }

            $operationId = (string) Str::uuid();
            $spend = PointTransaction::query()->create([
                'user_id' => $actor->id,
                'type' => PointTransactionType::Spend,
                'points' => -1,
                'reference_type' => 'RecipeMarketListing',
                'reference_id' => $listing->id,
                'description' => 'レシピ手動投票',
                'rule_code' => 'MANUAL_VOTE_SPEND',
                'rule_version' => '2026-10-15',
                'operation_id' => $operationId,
                'ledger_role' => 'VOTER_SPEND',
                'metadata' => ['recipe_market_listing_id' => $listing->id],
            ]);
            $authorEarn = null;
            if ($listing->free_at === null) {
                $authorEarn = PointTransaction::query()->create([
                    'user_id' => $listing->owner_user_id,
                    'type' => PointTransactionType::Earn,
                    'points' => 1,
                    'reference_type' => 'RecipeMarketListing',
                    'reference_id' => $listing->id,
                    'description' => 'レシピ手動投票 作者付与',
                    'rule_code' => 'MANUAL_VOTE_AUTHOR_EARN',
                    'rule_version' => '2026-10-15',
                    'operation_id' => $operationId,
                    'ledger_role' => 'AUTHOR_EARN',
                    'metadata' => ['voter_user_id' => $actor->id],
                ]);
            }
            $voteId = DB::table('manual_votes')->insertGetId([
                'operation_id' => $operationId,
                'user_id' => $actor->id,
                'recipe_market_listing_id' => $listing->id,
                'spend_transaction_id' => $spend->id,
                'author_transaction_id' => $authorEarn?->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('recipe_vote_events')->insert([
                'recipe_market_listing_id' => $listing->id,
                'user_id' => $actor->id,
                'type' => 'MANUAL',
                'value' => 1,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            RecipeMarketReaction::query()->updateOrCreate(
                ['recipe_market_listing_id' => $listing->id, 'user_id' => $actor->id],
                ['favorite' => true, 'favorited_at' => now()],
            );
            $this->audit->record(AuditAction::MarketManualVote, 'MANUAL_VOTE', $voteId, [], ['listing_id' => $listing->id, 'author_points_awarded' => $authorEarn ? 1 : 0], ['operation_id' => $operationId], $actor);

            return [
                'manual_vote_id' => $voteId,
                'points_spent' => 1,
                'author_points_awarded' => $authorEarn ? 1 : 0,
                'point_balance' => $this->points->balance($actor),
                'vote_count' => (int) DB::table('recipe_vote_events')->where('recipe_market_listing_id', $listing->id)->sum('value'),
                'favorite' => true,
            ];
        });
    }
}
