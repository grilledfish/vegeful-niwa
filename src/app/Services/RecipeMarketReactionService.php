<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\RecipeAcquisition;
use App\Models\RecipeMarketListing;
use App\Models\RecipeMarketReaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecipeMarketReactionService
{
    public function __construct(private readonly RecipeMarketService $market, private readonly AuditLogService $audit) {}

    public function favorite(RecipeMarketListing $listing, bool $enabled, User $actor): RecipeMarketReaction
    {
        return DB::transaction(function () use ($listing, $enabled, $actor): RecipeMarketReaction {
            $listing = $this->assertUsable($listing, $actor);
            $reaction = $this->lockedReaction($listing, $actor);
            $before = $reaction->favorite;
            $reaction->update(['favorite' => $enabled, 'favorited_at' => $enabled ? ($reaction->favorited_at ?? now()) : null]);
            if ($before !== $enabled) {
                $this->audit->record(AuditAction::MarketFavorite, 'RECIPE_MARKET_REACTION', $reaction->id, ['favorite' => $before], ['favorite' => $enabled], [], $actor);
            }

            return $reaction->fresh();
        });
    }

    public function rate(RecipeMarketListing $listing, int $rating, User $actor): RecipeMarketReaction
    {
        return DB::transaction(function () use ($listing, $rating, $actor): RecipeMarketReaction {
            $listing = $this->assertUsable($listing, $actor);
            $this->assertAcquired($listing, $actor);
            $reaction = $this->lockedReaction($listing, $actor);
            $before = $reaction->only(['rating', 'rating_status']);
            $reaction->update(['rating' => $rating, 'rating_status' => 'ACTIVE', 'rated_at' => now(), 'rating_cancelled_at' => null, 'moderation_reason' => null, 'moderated_by' => null, 'moderated_at' => null]);
            $this->audit->record(AuditAction::MarketRating, 'RECIPE_MARKET_REACTION', $reaction->id, $before, ['rating' => $rating, 'rating_status' => 'ACTIVE'], [], $actor);

            return $reaction->fresh();
        });
    }

    public function cancelRating(RecipeMarketListing $listing, User $actor): RecipeMarketReaction
    {
        return DB::transaction(function () use ($listing, $actor): RecipeMarketReaction {
            if ($actor->status->value !== 'ACTIVE' || $listing->owner_user_id === $actor->id) {
                throw ValidationException::withMessages(['listing' => 'この評価は取り消せません。']);
            }
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            $reaction = RecipeMarketReaction::query()
                ->where('recipe_market_listing_id', $listing->id)
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();
            if (! $reaction) {
                throw ValidationException::withMessages(['rating' => '取り消す評価がありません。']);
            }
            if ($reaction->rating_status !== 'ACTIVE') {
                return $reaction;
            }
            $reaction->update(['rating_status' => 'CANCELLED', 'rating_cancelled_at' => now()]);
            $this->audit->record(AuditAction::MarketRating, 'RECIPE_MARKET_REACTION', $reaction->id, ['rating_status' => 'ACTIVE'], ['rating_status' => 'CANCELLED'], [], $actor);

            return $reaction->fresh();
        });
    }

    public function moderate(RecipeMarketReaction $reaction, string $reason, User $actor): RecipeMarketReaction
    {
        return DB::transaction(function () use ($reaction, $reason, $actor): RecipeMarketReaction {
            if (! $actor->hasAnyRole(['ADMIN', 'OWNER'])) {
                abort(403);
            }
            $reaction = RecipeMarketReaction::query()->lockForUpdate()->findOrFail($reaction->id);
            $before = $reaction->rating_status;
            $reaction->update(['rating_status' => 'HIDDEN', 'moderation_reason' => $reason, 'moderated_by' => $actor->id, 'moderated_at' => now()]);
            $this->audit->record(AuditAction::MarketReactionModerate, 'RECIPE_MARKET_REACTION', $reaction->id, ['rating_status' => $before], ['rating_status' => 'HIDDEN', 'reason' => $reason], [], $actor);

            return $reaction->fresh();
        });
    }

    public function mine(User $actor): Builder
    {
        return RecipeMarketReaction::query()->with('listing.tags')->where('user_id', $actor->id)->where(function (Builder $query): void {
            $query->where('favorite', true)->orWhereNot('rating_status', 'NONE');
        })->latest('updated_at');
    }

    private function assertUsable(RecipeMarketListing $listing, User $actor): RecipeMarketListing
    {
        if ($actor->status->value !== 'ACTIVE' || $listing->owner_user_id === $actor->id || ! $this->market->publicQuery()->whereKey($listing->id)->exists()) {
            throw ValidationException::withMessages(['listing' => 'この公開レシピには操作できません。']);
        }

        return RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
    }

    private function assertAcquired(RecipeMarketListing $listing, User $actor): void
    {
        if (! RecipeAcquisition::query()
            ->where('user_id', $actor->id)
            ->where('recipe_market_listing_id', $listing->id)
            ->exists()) {
            throw ValidationException::withMessages(['rating' => 'レシピを購入・取得した後に評価できます。']);
        }
    }

    private function lockedReaction(RecipeMarketListing $listing, User $actor): RecipeMarketReaction
    {
        $reaction = RecipeMarketReaction::query()->where('recipe_market_listing_id', $listing->id)->where('user_id', $actor->id)->lockForUpdate()->first();

        return $reaction ?? RecipeMarketReaction::query()->create(['recipe_market_listing_id' => $listing->id, 'user_id' => $actor->id]);
    }
}
