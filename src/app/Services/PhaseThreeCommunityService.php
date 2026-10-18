<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\RecipeMarketComment;
use App\Models\RecipeMarketCommentReport;
use App\Models\RecipeMarketInteraction;
use App\Models\RecipeMarketListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PhaseThreeCommunityService
{
    public function __construct(private readonly RecipeMarketService $market, private readonly AuditLogService $audit) {}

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

    public function rate(RecipeMarketListing $listing, User $user, ?int $rating): RecipeMarketInteraction
    {
        $this->assertInteractable($listing, $user, true);

        return DB::transaction(function () use ($listing, $user, $rating): RecipeMarketInteraction {
            $interaction = RecipeMarketInteraction::query()->firstOrCreate(['recipe_market_listing_id' => $listing->id, 'user_id' => $user->id]);
            $interaction->update(['rating' => $rating, 'status' => 'VISIBLE']);

            return $interaction->fresh();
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

    private function commentData(RecipeMarketComment $comment): array
    {
        return ['id' => $comment->id, 'body' => $comment->body, 'author' => $comment->user?->marketProfile?->display_name ?? $comment->user?->display_name, 'created_at' => $comment->created_at?->toISOString(), 'updated_at' => $comment->updated_at?->toISOString()];
    }
}
