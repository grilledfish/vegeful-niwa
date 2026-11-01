<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\PointTransactionType;
use App\Models\PointTransaction;
use App\Models\RecipeMarketComment;
use App\Models\RecipeMarketCommentReport;
use App\Models\RecipeMarketInteraction;
use App\Models\RecipeMarketListing;
use App\Models\RecipeRatingPointState;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PhaseThreeCommunityService
{
    public function __construct(private readonly RecipeMarketService $market, private readonly AuditLogService $audit, private readonly PointService $points) {}

    public function search(array $filters): LengthAwarePaginator
    {
        $query = $this->market->publicQuery()
            ->withCount(['interactions as rating_count' => fn (Builder $q) => $q->where('status', 'VISIBLE')->whereNotNull('rating')])
            ->withAvg(['interactions as rating_average' => fn (Builder $q) => $q->where('status', 'VISIBLE')->whereNotNull('rating')], 'rating')
            ->when($filters['keyword'] ?? null, fn (Builder $q, string $v) => $q->where(fn (Builder $x) => $x->whereLike('title', "%{$v}%")->orWhereLike('description', "%{$v}%")))
            ->when($filters['ingredient'] ?? null, fn (Builder $q, string $v) => $q->whereHas('recipeVersion.items.ingredient', fn (Builder $x) => $x->whereLike('name', "%{$v}%")))
            ->when($filters['author'] ?? null, fn (Builder $q, string $v) => $q->whereHas('owner.marketProfile', fn (Builder $x) => $x->whereLike('display_name', "%{$v}%")))
            ->when($filters['tag'] ?? null, fn (Builder $q, string $v) => $q->whereJsonContains('tags', $v));
        if (($filters['sort'] ?? 'newest') === 'rating') {
            $query->reorder()->orderByDesc('rating_average')->orderByDesc('rating_count')->orderByDesc('id');
        } else {
            $query->reorder()->orderByDesc('published_at')->orderByDesc('id');
        }

        return $query->paginate($filters['per_page'] ?? 20)->through(fn (RecipeMarketListing $listing) => $this->publicData($listing));
    }

    public function show(string $identifier): array
    {
        $listing = $this->market->publicQuery()->withCount(['interactions as rating_count' => fn (Builder $q) => $q->where('status', 'VISIBLE')->whereNotNull('rating')])->withAvg(['interactions as rating_average' => fn (Builder $q) => $q->where('status', 'VISIBLE')->whereNotNull('rating')], 'rating')->where('public_identifier', $identifier)->firstOrFail();
        $data = $this->publicData($listing);
        $data['comments'] = $listing->comments()->where('status', 'VISIBLE')->with('user.marketProfile')->oldest()->get()->map(fn (RecipeMarketComment $comment) => $this->commentData($comment))->all();

        return $data;
    }

    public function favorite(RecipeMarketListing $listing, User $user, bool $favorite): RecipeMarketInteraction
    {
        $this->assertInteractable($listing, $user, false);

        return DB::transaction(function () use ($listing, $user, $favorite): RecipeMarketInteraction {
            $interaction = RecipeMarketInteraction::query()->firstOrCreate(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id]);
            $interaction->update(['favorite' => $favorite]);

            return $interaction->fresh();
        });
    }

    public function rate(RecipeMarketListing $listing, User $user, int $rating, string $operationId): array
    {
        $this->assertInteractable($listing, $user, true);

        return DB::transaction(function () use ($listing, $user, $rating, $operationId): array {
            $listing = $this->market->publicQuery()->lockForUpdate()->findOrFail($listing->id);
            User::query()->whereIn('id', [$user->id, $listing->owner_user_id])->orderBy('id')->lockForUpdate()->get();
            $interaction = RecipeMarketInteraction::query()->where(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id])->lockForUpdate()->first();
            $previousRating = $interaction?->rating;
            $previousStatus = $interaction?->status;
            $state = RecipeRatingPointState::query()->where(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id])->lockForUpdate()->first();
            if (! $state) {
                if ($this->points->balance($user) < 1) {
                    throw ValidationException::withMessages(['points' => '初回評価に必要なポイントが不足しています。']);
                }
                $state = RecipeRatingPointState::query()->create(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id, 'consumed' => true, 'rule_version' => '1']);
                $spend = PointTransaction::query()->create(['user_id' => $user->id, 'type' => PointTransactionType::Spend, 'points' => -1, 'reference_type' => 'RecipeRatingPointState', 'reference_id' => $state->id, 'description' => '星評価の初回登録', 'rule_code' => 'STAR_RATING_SPEND', 'rule_version' => '1', 'metadata' => ['listing_id' => $listing->id]]);
                $state->update(['spend_point_transaction_id' => $spend->id]);
            }
            $pointsSpent = $state->spend_point_transaction_id && ! $previousRating ? 1 : 0;
            $authorAwarded = 0;
            if ($rating >= 3 && ! $state->author_awarded) {
                $earn = PointTransaction::query()->create(['user_id' => $listing->owner_user_id, 'type' => PointTransactionType::Earn, 'points' => 1, 'reference_type' => 'RecipeRatingPointState', 'reference_id' => $state->id, 'description' => '星3以上の評価獲得', 'rule_code' => 'STAR_RATING_AUTHOR_EARN', 'rule_version' => '1', 'metadata' => ['listing_id' => $listing->id, 'rating_user_id' => $user->id]]);
                $state->update(['author_awarded' => true, 'author_point_transaction_id' => $earn->id]);
                $authorAwarded = 1;
            }
            $interaction ??= new RecipeMarketInteraction(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id]);
            $interaction->fill(['rating' => $rating, 'status' => 'VISIBLE'])->save();
            DB::table('recipe_rating_events')->insert(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id, 'operation' => 'SAVE', 'previous_rating' => $previousRating, 'rating' => $rating, 'previous_status' => $previousStatus, 'status' => 'VISIBLE', 'operation_id' => $operationId, 'occurred_at' => now()]);
            $this->audit->record(AuditAction::StarRatingSave, 'RECIPE_MARKET_INTERACTION', $interaction->id, ['rating' => $previousRating, 'status' => $previousStatus], ['rating' => $rating, 'status' => 'VISIBLE'], ['operation_id' => $operationId], $user);

            return $this->ratingResult($listing, $user, $pointsSpent, $authorAwarded, $state->fresh());
        });
    }

    public function cancelRating(RecipeMarketListing $listing, User $user, string $operationId): array
    {
        return DB::transaction(function () use ($listing, $user, $operationId): array {
            $interaction = RecipeMarketInteraction::query()->where(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id])->lockForUpdate()->firstOrFail();
            if ($interaction->rating === null || $interaction->status !== 'VISIBLE') {
                throw ValidationException::withMessages(['rating' => '有効な評価がありません。']);
            }
            $previousRating = $interaction->rating;
            $interaction->update(['status' => 'CANCELLED']);
            DB::table('recipe_rating_events')->insert(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id, 'operation' => 'CANCEL', 'previous_rating' => $previousRating, 'rating' => null, 'previous_status' => 'VISIBLE', 'status' => 'CANCELLED', 'operation_id' => $operationId, 'occurred_at' => now()]);
            $this->audit->record(AuditAction::StarRatingCancel, 'RECIPE_MARKET_INTERACTION', $interaction->id, ['rating' => $previousRating, 'status' => 'VISIBLE'], ['rating' => $previousRating, 'status' => 'CANCELLED'], ['operation_id' => $operationId], $user);
            $state = RecipeRatingPointState::query()->where(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id])->firstOrFail();

            return $this->ratingResult($listing, $user, 0, 0, $state);
        });
    }

    public function favorites(User $user): array
    {
        return RecipeMarketInteraction::query()->where('user_id', $user->id)->where('favorite', true)->with('listing')->latest()->get()->map(fn ($row) => ['public_identifier' => $row->listing?->public_identifier, 'title' => $row->listing?->title, 'rating' => $row->rating])->all();
    }

    public function comment(RecipeMarketListing $listing, User $user, string $body): array
    {
        $this->assertInteractable($listing, $user, false);
        $comment = RecipeMarketComment::query()->create(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id, 'body' => $body]);
        $this->audit->record(AuditAction::Create, 'RECIPE_MARKET_COMMENT', $comment->id, [], ['listing_id' => $listing->id], [], $user);

        return $this->commentData($comment->load('user.marketProfile'));
    }

    public function updateComment(RecipeMarketComment $comment, User $user, string $body): array
    {
        if ($comment->user_id !== $user->id || $comment->status !== 'VISIBLE' || $comment->created_at->lt(now()->subHours(24))) {
            abort(403);
        }
        DB::transaction(function () use ($comment, $user, $body): void {
            $comment->revisions()->create(['body' => $comment->body, 'edited_by' => $user->id, 'created_at' => now()]);
            $comment->update(['body' => $body]);
        });

        return $this->commentData($comment->fresh('user.marketProfile'));
    }

    public function hideComment(RecipeMarketComment $comment, User $user, ?string $reason = null, bool $moderator = false): void
    {
        if (! $moderator && $comment->user_id !== $user->id) {
            abort(403);
        }
        if ($moderator && ! $user->hasAnyRole(['ADMIN', 'OWNER'])) {
            abort(403);
        }
        if ($moderator && blank($reason)) {
            throw ValidationException::withMessages(['reason' => '運営非表示には理由が必要です。']);
        }
        $before = $comment->status;
        $comment->update(['status' => $moderator ? 'HIDDEN' : 'USER_HIDDEN', 'hidden_reason' => $reason, 'hidden_by' => $user->id, 'hidden_at' => now()]);
        $this->audit->record(AuditAction::Deactivate, 'RECIPE_MARKET_COMMENT', $comment->id, ['status' => $before], ['status' => $comment->status], ['reason' => $reason], $user);
    }

    public function reportComment(RecipeMarketComment $comment, User $user, array $data): RecipeMarketCommentReport
    {
        if ($comment->status !== 'VISIBLE') {
            abort(404);
        }

        return RecipeMarketCommentReport::query()->firstOrCreate(['recipe_market_comment_id' => $comment->id, 'reporter_user_id' => $user->id, 'status' => 'OPEN'], ['category' => $data['category'], 'description' => $data['description']]);
    }

    private function assertInteractable(RecipeMarketListing $listing, User $user, bool $rating): void
    {
        if (! $this->market->publicQuery()->whereKey($listing->id)->exists() || $user->status->value !== 'ACTIVE') {
            abort(404);
        }
        if ($rating && $listing->owner_user_id === $user->id) {
            throw ValidationException::withMessages(['rating' => '自作Listingは評価できません。']);
        }
    }

    private function publicData(RecipeMarketListing $listing): array
    {
        $distribution = RecipeMarketInteraction::query()->where('recipe_market_listing_id', $listing->id)->where('status', 'VISIBLE')->whereNotNull('rating')->selectRaw('rating, COUNT(*) aggregate')->groupBy('rating')->pluck('aggregate', 'rating');

        return [
            'public_identifier' => $listing->public_identifier, 'title' => $listing->title, 'description' => $listing->description, 'tags' => $listing->tags ?? [], 'published_at' => $listing->published_at?->toISOString(),
            'author' => ['display_name' => $listing->owner?->marketProfile?->display_name ?? $listing->owner?->display_name, 'bio' => $listing->owner?->marketProfile?->bio, 'icon_identifier' => $listing->owner?->marketProfile?->icon_identifier],
            'ingredients' => $listing->recipeVersion?->items->map(fn ($item) => ['name' => $item->ingredient?->name, 'quantity' => (string) $item->quantity, 'unit' => $item->unit])->values()->all() ?? [],
            'images' => $listing->images->where('status', 'READY')->map(fn ($image) => ['public_identifier' => $image->public_identifier, 'role' => $image->image_role])->values()->all(),
            'rating' => ['average' => $listing->rating_average === null ? null : bcadd((string) $listing->rating_average, '0', 2), 'count' => (int) $listing->rating_count, 'distribution' => collect(range(1, 5))->mapWithKeys(fn ($n) => [(string) $n => (int) ($distribution[$n] ?? 0)])->all()],
        ];
    }

    private function ratingResult(RecipeMarketListing $listing, User $user, int $spent, int $awarded, RecipeRatingPointState $state): array
    {
        $listing = RecipeMarketListing::query()->withCount(['interactions as rating_count' => fn (Builder $q) => $q->where('status', 'VISIBLE')->whereNotNull('rating')])->withAvg(['interactions as rating_average' => fn (Builder $q) => $q->where('status', 'VISIBLE')->whereNotNull('rating')], 'rating')->findOrFail($listing->id);
        $data = $this->publicData($listing);
        $interaction = RecipeMarketInteraction::query()->where(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id])->first();

        return ['my_rating' => $interaction?->status === 'VISIBLE' ? $interaction->rating : null, 'rating' => $data['rating'], 'points_spent' => $spent, 'author_points_awarded' => $awarded, 'point_balance' => $this->points->balance($user), 'consumption_required' => false, 'author_awarded_ever' => $state->author_awarded];
    }

    private function commentData(RecipeMarketComment $comment): array
    {
        return ['id' => $comment->id, 'body' => $comment->body, 'author' => $comment->user?->marketProfile?->display_name ?? $comment->user?->display_name, 'created_at' => $comment->created_at?->toISOString(), 'updated_at' => $comment->updated_at?->toISOString()];
    }
}
