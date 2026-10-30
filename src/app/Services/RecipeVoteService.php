<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\PointTransactionType;
use App\Models\PointTransaction;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVote;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecipeVoteService
{
    public function __construct(private readonly RecipeMarketService $market, private readonly PointService $points) {}

    public function vote(RecipeMarketListing $listing, User $voter): RecipeVote
    {
        try {
            return DB::transaction(function () use ($listing, $voter): RecipeVote {
                $listing = $this->market->publicQuery()->lockForUpdate()->findOrFail($listing->id);
                if ($listing->owner_user_id === $voter->id) {
                    throw ValidationException::withMessages(['vote' => '自作レシピには投票できません。']);
                }
                User::query()->whereIn('id', [$voter->id, $listing->owner_user_id])->orderBy('id')->lockForUpdate()->get();
                if ($this->points->balance($voter) < 1) {
                    throw ValidationException::withMessages(['points' => 'ポイントが不足しています。']);
                }
                $kind = $listing->recipe?->type?->value === 'MY' ? 'ORIGINAL_FREE' : 'STANDARD';
                $vote = RecipeVote::query()->create(['vote_subject_id' => $listing->recipe_id, 'recipe_market_listing_id' => $listing->id, 'voter_user_id' => $voter->id, 'author_user_id' => $listing->owner_user_id, 'recipe_kind' => $kind, 'status' => 'VALID', 'voted_at' => now()]);
                $spend = PointTransaction::query()->create(['user_id' => $voter->id, 'type' => PointTransactionType::Spend, 'points' => -1, 'reference_type' => 'RecipeVote', 'reference_id' => $vote->id, 'recipe_vote_id' => $vote->id, 'description' => 'レシピ投票', 'rule_code' => 'RECIPE_VOTE']);
                $authorTx = null;
                if ($kind !== 'ORIGINAL_FREE') {
                    $authorTx = PointTransaction::query()->create(['user_id' => $listing->owner_user_id, 'type' => PointTransactionType::Earn, 'points' => 1, 'reference_type' => 'RecipeVote', 'reference_id' => $vote->id, 'recipe_vote_id' => $vote->id, 'description' => 'レシピ投票獲得', 'rule_code' => 'RECIPE_VOTE_AUTHOR']);
                }
                $vote->update(['voter_point_transaction_id' => $spend->id, 'author_point_transaction_id' => $authorTx?->id]);
                app(AuditLogService::class)->record(AuditAction::PointSpend, 'RECIPE_VOTE', $vote->id, [], ['status' => 'VALID'], ['voter_transaction_id' => $spend->id, 'author_transaction_id' => $authorTx?->id], $voter);

                return $vote->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'このレシピ系列には投票済みです。');
        }
    }
}
