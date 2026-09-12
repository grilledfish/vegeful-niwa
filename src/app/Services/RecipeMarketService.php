<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Exceptions\RecipeStateException;
use App\Models\Recipe;
use App\Models\RecipeMarketListing;
use App\Models\RecipeMarketReview;
use App\Models\RecipeVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecipeMarketService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function publicQuery(): Builder
    {
        return RecipeMarketListing::query()
            ->with(['recipe', 'recipeVersion.items.ingredient', 'owner'])
            ->whereIn('status', ['PUBLIC', 'PUBLISHED'])
            ->whereHas('owner', fn (Builder $query) => $query->where('status', 'ACTIVE'))
            ->where(function (Builder $query): void {
                $query->whereIn('status', ['PUBLISHED'])->orWhere('legacy_public', true)->orWhereHas('reviews', fn (Builder $review) => $review->where('status', 'APPROVED')->whereColumn('recipe_version_id', 'recipe_market_listings.recipe_version_id'));
            })
            ->whereHas('recipeVersion', fn (Builder $query) => $query->whereColumn('recipe_id', 'recipe_market_listings.recipe_id'))
            ->latest('published_at');
    }

    public function create(array $data, User $actor): RecipeMarketListing
    {
        return DB::transaction(function () use ($data, $actor): RecipeMarketListing {
            [$recipe, $version] = $this->assertOwnership($data['recipe_id'], $data['recipe_version_id'], $actor);
            $listing = RecipeMarketListing::query()->create([
                'recipe_id' => $recipe->id,
                'recipe_version_id' => $version->id,
                'owner_user_id' => $actor->id,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'status' => 'DRAFT',
            ]);
            $this->audit->record(AuditAction::MarketListingCreate, 'RECIPE_MARKET_LISTING', $listing->id, [], $listing->only(['recipe_id', 'recipe_version_id', 'owner_user_id', 'title', 'description', 'status']), [], $actor);

            return $listing->fresh(['recipe', 'recipeVersion', 'owner']);
        });
    }

    public function update(RecipeMarketListing $listing, array $data, User $actor): RecipeMarketListing
    {
        return DB::transaction(function () use ($listing, $data, $actor): RecipeMarketListing {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (in_array($listing->status, ['PUBLIC', 'PUBLISHED', 'SUSPENDED', 'ARCHIVED'], true)) {
                throw new RecipeStateException('公開済み・停止中・アーカイブ済みListingは更新できません。');
            }
            [$recipe, $version] = $this->assertOwnership($data['recipe_id'] ?? $listing->recipe_id, $data['recipe_version_id'] ?? $listing->recipe_version_id, $actor);
            $before = $listing->only(['recipe_id', 'recipe_version_id', 'title', 'description', 'status']);
            $listing->update(['recipe_id' => $recipe->id, 'recipe_version_id' => $version->id, 'title' => $data['title'] ?? $listing->title, 'description' => $data['description'] ?? $listing->description]);
            $this->audit->record(AuditAction::Update, 'RECIPE_MARKET_LISTING', $listing->id, $before, $listing->fresh()->only(['recipe_id', 'recipe_version_id', 'title', 'description', 'status']), [], $actor);

            return $listing->fresh(['recipe', 'recipeVersion', 'owner']);
        });
    }

    public function submit(RecipeMarketListing $listing, array $checklist, User $actor): RecipeMarketReview
    {
        return DB::transaction(function () use ($listing, $checklist, $actor): RecipeMarketReview {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! in_array($listing->status, ['DRAFT', 'PRIVATE'], true)) {
                throw new RecipeStateException('DRAFTまたはPRIVATEのListingだけ申請できます。');
            }
            [$recipe, $version] = $this->assertOwnership($listing->recipe_id, $listing->recipe_version_id, $actor);
            if ($listing->reviews()->whereIn('status', ['SUBMITTED'])->exists()) {
                throw new RecipeStateException('未処理の申請が既に存在します。');
            }
            $next = ((int) $listing->reviews()->max('submission_no')) + 1;
            $review = $listing->reviews()->create(['recipe_version_id' => $version->id, 'applicant_user_id' => $actor->id, 'status' => 'SUBMITTED', 'submission_no' => $next, 'submitted_at' => now(), 'checklist' => $checklist]);
            if ($listing->status === 'DRAFT') {
                $listing->update(['status' => 'PRIVATE']);
            }
            $this->audit->record(AuditAction::MarketListingSubmit, 'RECIPE_MARKET_LISTING', $listing->id, [], ['status' => $listing->status, 'review_id' => $review->id, 'recipe_version_id' => $version->id], [], $actor);

            return $review->fresh();
        });
    }

    public function review(RecipeMarketListing $listing, array $data, User $actor): RecipeMarketReview
    {
        return DB::transaction(function () use ($listing, $data, $actor): RecipeMarketReview {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            $review = $listing->reviews()->where('status', 'SUBMITTED')->latest('submission_no')->lockForUpdate()->first();
            if (! $review) {
                throw new RecipeStateException('審査中の申請がありません。');
            }
            if ($review->applicant_user_id === $actor->id) {
                throw new RecipeStateException('投稿者本人は自分のListingを承認できません。');
            }
            $status = $data['status'];
            if (in_array($status, ['RETURNED', 'REJECTED'], true) && trim((string) ($data['reason'] ?? '')) === '') {
                throw new RecipeStateException('差戻し・却下には理由が必要です。');
            }
            $review->update(['status' => $status, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'reason' => $data['reason'] ?? null, 'checklist' => $data['checklist'] ?? $review->checklist]);
            $this->audit->record(AuditAction::MarketListingReview, 'RECIPE_MARKET_REVIEW', $review->id, ['status' => 'SUBMITTED'], $review->only(['status', 'reviewed_by', 'reviewed_at', 'reason']), [], $actor);

            return $review->fresh();
        });
    }

    public function publish(RecipeMarketListing $listing, string $status, User $actor): RecipeMarketListing
    {
        return DB::transaction(function () use ($listing, $status, $actor): RecipeMarketListing {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! in_array($status, ['LINK', 'PUBLIC'], true) || ! in_array($listing->status, ['PRIVATE', 'LINK', 'PUBLIC', 'PUBLISHED'], true)) {
                throw new RecipeStateException('指定された公開状態へ変更できません。');
            }
            $this->assertApproved($listing);
            $token = null;
            if ($status === 'LINK' && ! $listing->link_token_hash) {
                $token = $this->rotateTokenLocked($listing);
            }
            $before = $listing->status;
            $listing->update(['status' => $status, 'published_at' => $listing->published_at ?? now(), 'unpublished_at' => null, 'status_reason' => null, 'legacy_public' => false]);
            $this->audit->record(AuditAction::MarketListingPublish, 'RECIPE_MARKET_LISTING', $listing->id, ['status' => $before], ['status' => $status], [], $actor);

            $result = $listing->fresh(['recipe', 'recipeVersion', 'owner']);
            if ($token !== null) {
                $result->setAttribute('link_token', $token);
            }

            return $result;
        });
    }

    public function unpublish(RecipeMarketListing $listing, string $status, User $actor): RecipeMarketListing
    {
        return DB::transaction(function () use ($listing, $status, $actor): RecipeMarketListing {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! in_array($status, ['LINK', 'PRIVATE'], true) || ! in_array($listing->status, ['PUBLIC', 'PUBLISHED', 'LINK'], true)) {
                throw new RecipeStateException('公開終了できない状態です。');
            }
            if ($status === 'LINK' && ! $listing->link_token_hash) {
                $this->rotateTokenLocked($listing);
            }
            $listing->update(['status' => $status, 'unpublished_at' => now()]);
            $this->audit->record(AuditAction::MarketListingUnpublish, 'RECIPE_MARKET_LISTING', $listing->id, [], ['status' => $status], [], $actor);

            return $listing->fresh();
        });
    }

    public function suspend(RecipeMarketListing $listing, string $reason, User $actor): RecipeMarketListing
    {
        return DB::transaction(function () use ($listing, $reason, $actor): RecipeMarketListing {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! in_array($listing->status, ['PUBLIC', 'PUBLISHED', 'LINK'], true)) {
                throw new RecipeStateException('公開中またはLINK公開中のListingだけ停止できます。');
            }
            $listing->update(['status' => 'SUSPENDED', 'status_reason' => $reason, 'unpublished_at' => now(), 'link_token_revoked_at' => now()]);
            $this->audit->record(AuditAction::MarketListingSuspend, 'RECIPE_MARKET_LISTING', $listing->id, [], ['status' => 'SUSPENDED', 'reason' => $reason], [], $actor);

            return $listing->fresh();
        });
    }

    public function archive(RecipeMarketListing $listing, string $reason, User $actor): RecipeMarketListing
    {
        return DB::transaction(function () use ($listing, $reason, $actor): RecipeMarketListing {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if ($listing->status === 'ARCHIVED') {
                throw new RecipeStateException('アーカイブ済みListingは変更できません。');
            }
            $listing->update(['status' => 'ARCHIVED', 'status_reason' => $reason ?: null, 'unpublished_at' => now(), 'link_token_revoked_at' => now()]);
            $this->audit->record(AuditAction::MarketListingArchive, 'RECIPE_MARKET_LISTING', $listing->id, [], ['status' => 'ARCHIVED', 'reason' => $reason], [], $actor);

            return $listing->fresh();
        });
    }

    public function rotateToken(RecipeMarketListing $listing, User $actor): array
    {
        return DB::transaction(function () use ($listing, $actor): array {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! in_array($listing->status, ['LINK', 'PRIVATE'], true)) {
                throw new RecipeStateException('LINK tokenを発行できる状態ではありません。');
            }
            $token = $this->rotateTokenLocked($listing);
            $this->audit->record(AuditAction::MarketListingTokenRotate, 'RECIPE_MARKET_LISTING', $listing->id, [], ['status' => $listing->status], ['token_returned' => true], $actor);

            return ['listing' => $listing->fresh(), 'token' => $token];
        });
    }

    public function findByToken(string $token): ?RecipeMarketListing
    {
        return RecipeMarketListing::query()->with(['recipe', 'recipeVersion.items.ingredient', 'owner'])->whereIn('status', ['LINK', 'PUBLIC'])->whereNull('link_token_revoked_at')->where('link_token_hash', hash('sha256', $token))->whereHas('owner', fn (Builder $query) => $query->where('status', 'ACTIVE'))->first();
    }

    private function assertOwnership(int $recipeId, int $versionId, User $actor): array
    {
        $recipe = Recipe::query()->findOrFail($recipeId);
        $version = RecipeVersion::query()->with('recipe')->findOrFail($versionId);
        if ($version->recipe_id !== $recipe->id || ($recipe->type->value === 'MY' && $recipe->owner_user_id !== $actor->id) || ($recipe->type->value === 'STANDARD' && ! $actor->hasAnyRole(['ADMIN', 'OWNER']))) {
            throw new RecipeStateException('RecipeとRecipeVersionの所有関係が不正です。');
        }
        if ($version->status->value !== 'DRAFT' && ! $actor->hasAnyRole(['ADMIN', 'OWNER'])) {
            throw new RecipeStateException('公開対象のRecipeVersionを本人以外が変更できません。');
        }

        return [$recipe, $version];
    }

    private function assertApproved(RecipeMarketListing $listing): void
    {
        if ($listing->legacy_public) {
            return;
        }
        $approved = $listing->reviews()->where('status', 'APPROVED')->where('recipe_version_id', $listing->recipe_version_id)->exists();
        if (! $approved) {
            throw new RecipeStateException('審査承認済みのRecipeVersionだけ公開できます。');
        }
    }

    private function rotateTokenLocked(RecipeMarketListing $listing): string
    {
        $token = Str::random(64);
        $listing->update(['link_token_hash' => hash('sha256', $token), 'link_token_issued_at' => now(), 'link_token_revoked_at' => null]);

        return $token;
    }
}
