<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Exceptions\RecipeStateException;
use App\Models\Recipe;
use App\Models\RecipeAcquisition;
use App\Models\RecipeMarketAppeal;
use App\Models\RecipeMarketConsent;
use App\Models\RecipeMarketImage;
use App\Models\RecipeMarketListing;
use App\Models\RecipeMarketProfile;
use App\Models\RecipeMarketReport;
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
            ->with(['recipe', 'recipeVersion.items.ingredient', 'owner.marketProfile', 'tags', 'reactions' => fn ($query) => $query->where('rating_status', 'ACTIVE')->whereNotNull('rating'), 'comments' => fn ($query) => $query->with('user.marketProfile')->where('status', 'VISIBLE')->oldest(), 'images' => fn ($query) => $query->where('status', 'READY')->orderBy('sort_order')])
            ->whereIn('status', ['PUBLIC', 'PUBLISHED'])
            ->whereHas('owner', fn (Builder $query) => $query->where('status', 'ACTIVE')->whereDoesntHave('marketProfile', fn (Builder $profile) => $profile->whereIn('status', ['SUSPENDED', 'DISABLED', 'DELETED', 'WITHDRAWN'])))
            ->where(function (Builder $query): void {
                $query->whereIn('status', ['PUBLISHED'])->orWhere('legacy_public', true)->orWhereHas('reviews', fn (Builder $review) => $review->where('status', 'APPROVED')->whereColumn('recipe_version_id', 'recipe_market_listings.recipe_version_id'));
            })
            ->whereHas('recipeVersion', fn (Builder $query) => $query->whereColumn('recipe_id', 'recipe_market_listings.recipe_id'));
    }

    public function publicSearch(array $filters): Builder
    {
        $query = $this->publicQuery()
            ->when($filters['keyword'] ?? null, function (Builder $query, string $keyword): void {
                $query->where(function (Builder $query) use ($keyword): void {
                    $query->whereLike('title', '%'.$keyword.'%')->orWhereLike('description', '%'.$keyword.'%')->orWhereHas('recipe', fn (Builder $recipe) => $recipe->whereLike('name', '%'.$keyword.'%')->orWhereLike('description', '%'.$keyword.'%'));
                });
            })
            ->when($filters['tag'] ?? null, fn (Builder $query, string $tag) => $query->whereHas('tags', fn (Builder $tags) => $tags->where('tag', $tag)))
            ->when($filters['ingredient'] ?? null, fn (Builder $query, string $ingredient) => $query->whereHas('recipeVersion.items.ingredient', fn (Builder $ingredients) => $ingredients->whereLike('name', '%'.$ingredient.'%')))
            ->when($filters['author'] ?? null, fn (Builder $query, string $author) => $query->whereHas('owner.marketProfile', fn (Builder $profile) => $profile->whereLike('display_name', '%'.$author.'%')));

        return match ($filters['sort'] ?? 'newest') {
            'rating' => $query->withAvg(['reactions as rating_average' => fn (Builder $ratings) => $ratings->where('rating_status', 'ACTIVE')->whereNotNull('rating')], 'rating')->orderByDesc('rating_average')->orderByDesc('published_at')->orderByDesc('id'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };
    }

    public function acquire(RecipeMarketListing $listing, User $actor): RecipeAcquisition
    {
        return DB::transaction(function () use ($listing, $actor): RecipeAcquisition {
            $locked = RecipeMarketListing::query()->with(['recipe', 'recipeVersion.items.ingredient', 'owner.marketProfile', 'images'])->lockForUpdate()->findOrFail($listing->id);
            if (! $this->publicQuery()->whereKey($locked->id)->exists()) {
                abort(404);
            }
            $acquisition = RecipeAcquisition::query()->where('user_id', $actor->id)->where('recipe_market_listing_id', $locked->id)->lockForUpdate()->first();
            if ($acquisition) {
                return $acquisition->fresh();
            }
            $acquisition = RecipeAcquisition::query()->create(['user_id' => $actor->id, 'recipe_market_listing_id' => $locked->id, 'recipe_id' => $locked->recipe_id, 'recipe_version_id' => $locked->recipe_version_id, 'acquired_at' => now(), 'snapshot_version' => '1', 'market_snapshot' => $this->snapshotForListing($locked, $actor)]);
            $this->audit->record(AuditAction::RecipeAcquire, 'RECIPE_ACQUISITION', $acquisition->id, [], ['listing_id' => $locked->id, 'snapshot_version' => '1'], [], $actor);

            return $acquisition->fresh();
        });
    }

    public function snapshotForListing(RecipeMarketListing $listing, ?User $capturedBy = null): array
    {
        $listing->loadMissing(['recipe', 'recipeVersion.items.ingredient', 'owner.marketProfile', 'images']);

        return [
            'snapshot_version' => '1',
            'captured_at' => now()->toISOString(),
            'captured_by' => $capturedBy?->id,
            'listing' => ['id' => $listing->id, 'status' => $listing->status, 'title' => $listing->title, 'description' => $listing->description],
            'recipe' => ['id' => $listing->recipe_id, 'version_id' => $listing->recipe_version_id, 'version_no' => $listing->recipeVersion?->version_no, 'name' => $listing->recipe?->name, 'description' => $listing->recipe?->description, 'items' => $listing->recipeVersion?->items->map(fn ($item) => ['ingredient_id' => $item->ingredient_id, 'ingredient_name' => $item->ingredient?->name, 'quantity' => (string) $item->quantity, 'unit' => $item->unit, 'sort_order' => $item->sort_order])->values()->all() ?? []],
            'author' => ['display_name' => $listing->owner?->marketProfile?->display_name ?? $listing->owner?->display_name, 'bio' => $listing->owner?->marketProfile?->bio, 'icon_identifier' => $listing->owner?->marketProfile?->icon_identifier],
            'images' => $listing->images->where('status', 'READY')->sortBy('sort_order')->map(fn ($image) => ['public_identifier' => $image->public_identifier, 'role' => $image->image_role, 'variant' => 'thumbnail', 'sort_order' => $image->sort_order, 'is_primary' => $image->is_primary])->values()->all(),
        ];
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
            $this->syncTags($listing, $data['tags'] ?? []);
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
            if (array_key_exists('tags', $data)) {
                $this->syncTags($listing, $data['tags']);
            }
            $this->audit->record(AuditAction::Update, 'RECIPE_MARKET_LISTING', $listing->id, $before, $listing->fresh()->only(['recipe_id', 'recipe_version_id', 'title', 'description', 'status']), [], $actor);

            return $listing->fresh(['recipe', 'recipeVersion', 'owner']);
        });
    }

    private function syncTags(RecipeMarketListing $listing, array $tags): void
    {
        $normalized = collect($tags)->map(fn (string $tag): string => mb_strtolower(trim($tag)))->filter()->unique()->values();
        $listing->tags()->whereNotIn('tag', $normalized)->delete();
        foreach ($normalized as $tag) {
            $listing->tags()->firstOrCreate(['tag' => $tag]);
        }
    }

    public function submit(RecipeMarketListing $listing, array $checklist, User $actor): RecipeMarketReview
    {
        return DB::transaction(function () use ($listing, $checklist, $actor): RecipeMarketReview {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! in_array($listing->status, ['DRAFT', 'PRIVATE'], true)) {
                throw new RecipeStateException('DRAFTまたはPRIVATEのListingだけ申請できます。');
            }
            [$recipe, $version] = $this->assertOwnership($listing->recipe_id, $listing->recipe_version_id, $actor);
            if (! $this->hasValidConsent($listing, $version->id)) {
                $this->recordConsentLocked($listing, $version->id, $checklist, $actor);
            }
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
        return RecipeMarketListing::query()->with(['recipe', 'recipeVersion.items.ingredient', 'owner.marketProfile'])->whereIn('status', ['LINK', 'PUBLIC'])->whereNull('link_token_revoked_at')->where('link_token_hash', hash('sha256', $token))->whereHas('owner', fn (Builder $query) => $query->where('status', 'ACTIVE')->whereDoesntHave('marketProfile', fn (Builder $profile) => $profile->whereIn('status', ['SUSPENDED', 'DISABLED', 'DELETED', 'WITHDRAWN'])))->first();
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

    public function recordConsent(RecipeMarketListing $listing, array $data, User $actor): RecipeMarketConsent
    {
        return DB::transaction(function () use ($listing, $data, $actor): RecipeMarketConsent {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! $this->canManageListing($listing, $actor) || $listing->status === 'ARCHIVED') {
                throw new RecipeStateException('同意を記録できないListingです。');
            }
            $versionId = $listing->recipe_version_id;
            $consent = $this->recordConsentLocked($listing, $versionId, $data, $actor);
            $this->audit->record(AuditAction::MarketConsent, 'RECIPE_MARKET_CONSENT', $consent->id, [], ['listing_id' => $listing->id, 'recipe_version_id' => $versionId, 'consent_version' => $consent->consent_version, 'items' => $consent->items], [], $actor);

            return $consent->fresh();
        });
    }

    public function consents(RecipeMarketListing $listing, User $actor): array
    {
        if (! $this->canManageListing($listing, $actor) && ! $actor->hasAnyRole(['ADMIN', 'OWNER'])) {
            throw new RecipeStateException('同意履歴を閲覧できません。');
        }

        return $listing->consents()->latest()->get()->map(fn (RecipeMarketConsent $c) => $c->only(['id', 'recipe_market_listing_id', 'recipe_version_id', 'consented_by', 'consent_version', 'items', 'consented_at', 'withdrawn_at', 'withdrawal_reason']))->all();
    }

    public function updateProfile(array $data, User $actor): RecipeMarketProfile
    {
        return DB::transaction(function () use ($data, $actor): RecipeMarketProfile {
            $profile = RecipeMarketProfile::query()->firstOrNew(['user_id' => $actor->id]);
            $before = $profile->exists ? $profile->only(['display_name', 'bio', 'icon_identifier', 'status']) : [];
            $profile->fill(['display_name' => $data['display_name'] ?? $actor->display_name, 'bio' => $data['bio'] ?? null, 'icon_identifier' => $data['icon_identifier'] ?? null, 'status' => $profile->status ?? 'ACTIVE']);
            $profile->save();
            $this->audit->record(AuditAction::MarketProfileUpdate, 'RECIPE_MARKET_PROFILE', $profile->id, $before, $profile->only(['display_name', 'bio', 'icon_identifier', 'status']), [], $actor);

            return $profile->fresh();
        });
    }

    public function myProfile(User $actor): ?array
    {
        $profile = RecipeMarketProfile::query()->where('user_id', $actor->id)->first();
        if (! $profile) {
            return null;
        }

        $image = null;
        if ($profile->icon_identifier) {
            $image = RecipeMarketImage::query()
                ->where('user_id', $actor->id)
                ->where('image_role', 'PROFILE')
                ->where('public_identifier', $profile->icon_identifier)
                ->where('status', 'READY')
                ->first();
        }

        return [
            'display_name' => $profile->display_name,
            'bio' => $profile->bio,
            'icon_identifier' => $profile->icon_identifier,
            'icon_url' => $image ? $this->profileImageUrl($image) : null,
            'status' => $profile->status,
            'updated_at' => $profile->updated_at?->toISOString(),
        ];
    }

    private function profileImageUrl(RecipeMarketImage $image): string
    {
        return app(RecipeMarketImageService::class)->issueUrl($image, 'thumbnail');
    }

    public function changeProfileStatus(string $status, string $reason, User $actor): RecipeMarketProfile
    {
        return DB::transaction(function () use ($status, $reason, $actor): RecipeMarketProfile {
            if (! in_array($status, ['ACTIVE', 'SUSPENDED', 'DISABLED', 'DELETED', 'WITHDRAWN'], true) || trim($reason) === '') {
                throw new RecipeStateException('作者状態または理由が不正です。');
            }
            $profile = RecipeMarketProfile::query()->firstOrCreate(['user_id' => $actor->id], ['display_name' => $actor->display_name, 'status' => 'ACTIVE']);
            $before = $profile->status;
            $profile->update(['status' => $status, 'status_changed_at' => now(), 'status_changed_by' => $actor->id, 'status_reason' => $reason]);
            if ($status !== 'ACTIVE') {
                RecipeMarketListing::query()->where('owner_user_id', $actor->id)->whereIn('status', ['PUBLIC', 'LINK'])->lockForUpdate()->get()->each(function (RecipeMarketListing $listing) use ($reason, $actor): void {
                    $listing->update(['status' => 'SUSPENDED', 'status_reason' => $reason, 'unpublished_at' => now(), 'link_token_revoked_at' => now()]);
                    $this->audit->record(AuditAction::MarketListingSuspend, 'RECIPE_MARKET_LISTING', $listing->id, [], ['status' => 'SUSPENDED', 'reason' => $reason, 'source' => 'AUTHOR_STATUS'], [], $actor);
                });
            }
            $this->audit->record(AuditAction::MarketProfileUpdate, 'RECIPE_MARKET_PROFILE', $profile->id, ['status' => $before], ['status' => $status, 'reason' => $reason], [], $actor);

            return $profile->fresh();
        });
    }

    public function report(RecipeMarketListing $listing, array $data, User $actor): RecipeMarketReport
    {
        return DB::transaction(function () use ($listing, $data, $actor): RecipeMarketReport {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! $this->publicQuery()->whereKey($listing->id)->exists()) {
                abort(404);
            }
            $duplicate = $listing->reports()->where('reporter_user_id', $actor->id)->where('category', $data['category'])->whereIn('status', ['OPEN', 'UNDER_REVIEW', 'ACTION_REQUIRED'])->first();
            if ($duplicate) {
                throw new RecipeStateException('同じ未処理通報が既に存在します。');
            }
            $report = $listing->reports()->create(['reporter_user_id' => $actor->id, 'category' => $data['category'], 'description' => $data['description'], 'claimed_rights_holder' => $data['claimed_rights_holder'] ?? null, 'priority' => $data['priority'] ?? 'NORMAL']);
            $this->audit->record(AuditAction::MarketReport, 'RECIPE_MARKET_REPORT', $report->id, [], $report->only(['recipe_market_listing_id', 'category', 'status', 'priority']), [], $actor);

            return $report->fresh();
        });
    }

    public function reports(array $filters = []): Builder
    {
        return RecipeMarketReport::query()->with(['listing', 'actions'])->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->latest();
    }

    public function resolveReport(RecipeMarketReport $report, array $data, User $actor): RecipeMarketReport
    {
        return DB::transaction(function () use ($report, $data, $actor): RecipeMarketReport {
            $report = RecipeMarketReport::query()->lockForUpdate()->findOrFail($report->id);
            $to = $data['status'];
            $before = $report->status;
            $report->update(['status' => $to, 'assigned_to' => $data['assigned_to'] ?? $report->assigned_to, 'investigation_result' => $data['investigation_result'] ?? $report->investigation_result, 'action' => $data['action'] ?? $report->action, 'resolved_at' => in_array($to, ['RESOLVED', 'REJECTED', 'DUPLICATE'], true) ? now() : null, 'resolved_by' => in_array($to, ['RESOLVED', 'REJECTED', 'DUPLICATE'], true) ? $actor->id : null]);
            $report->actions()->create(['actor_user_id' => $actor->id, 'from_status' => $before, 'to_status' => $to, 'note' => $data['note'] ?? null, 'created_at' => now()]);
            $this->audit->record(AuditAction::MarketReportResolve, 'RECIPE_MARKET_REPORT', $report->id, ['status' => $before], ['status' => $to, 'action' => $report->action], [], $actor);

            return $report->fresh();
        });
    }

    public function appeal(RecipeMarketListing $listing, array $data, User $actor): RecipeMarketAppeal
    {
        return DB::transaction(function () use ($listing, $data, $actor): RecipeMarketAppeal {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if ($listing->owner_user_id !== $actor->id || $listing->status !== 'SUSPENDED') {
                throw new RecipeStateException('異議申立ての対象ではありません。');
            }
            if ($listing->appeals()->where('appellant_user_id', $actor->id)->whereIn('status', ['SUBMITTED', 'UNDER_REVIEW'])->exists()) {
                throw new RecipeStateException('未処理の異議申立てが既に存在します。');
            }
            $appeal = $listing->appeals()->create(['recipe_market_review_id' => $listing->reviews()->latest('submission_no')->value('id'), 'appellant_user_id' => $actor->id, 'claim' => $data['claim'], 'materials' => $data['materials'] ?? null]);
            $this->audit->record(AuditAction::MarketAppeal, 'RECIPE_MARKET_APPEAL', $appeal->id, [], ['listing_id' => $listing->id, 'status' => 'SUBMITTED'], [], $actor);

            return $appeal->fresh();
        });
    }

    public function reviewAppeal(RecipeMarketAppeal $appeal, array $data, User $actor): RecipeMarketAppeal
    {
        return DB::transaction(function () use ($appeal, $data, $actor): RecipeMarketAppeal {
            $appeal = RecipeMarketAppeal::query()->with('listing')->lockForUpdate()->findOrFail($appeal->id);
            if ($appeal->appellant_user_id === $actor->id) {
                throw new RecipeStateException('申立人本人は判断できません。');
            }
            if ($appeal->status !== 'SUBMITTED' && $appeal->status !== 'UNDER_REVIEW') {
                throw new RecipeStateException('判断できない異議申立てです。');
            }
            $appeal->update(['status' => $data['status'], 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_reason' => $data['reason'] ?? null]);
            $this->audit->record(AuditAction::MarketAppealReview, 'RECIPE_MARKET_APPEAL', $appeal->id, ['status' => 'SUBMITTED'], $appeal->only(['status', 'decided_by', 'decided_at', 'decision_reason']), [], $actor);

            return $appeal->fresh();
        });
    }

    public function reopen(RecipeMarketListing $listing, User $actor): RecipeMarketListing
    {
        return DB::transaction(function () use ($listing, $actor): RecipeMarketListing {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            if ($listing->status !== 'SUSPENDED' || ! $actor->hasAnyRole(['ADMIN', 'OWNER'])) {
                throw new RecipeStateException('再審査準備できないListingです。');
            }
            $listing->update(['status' => 'PRIVATE', 'status_reason' => null, 'link_token_revoked_at' => now()]);
            $this->audit->record(AuditAction::MarketListingReopen, 'RECIPE_MARKET_LISTING', $listing->id, ['status' => 'SUSPENDED'], ['status' => 'PRIVATE'], [], $actor);

            return $listing->fresh();
        });
    }

    private function canManageListing(RecipeMarketListing $listing, User $actor): bool
    {
        return $listing->owner_user_id === $actor->id || $actor->hasAnyRole(['ADMIN', 'OWNER']);
    }

    private function hasValidConsent(RecipeMarketListing $listing, int $versionId): bool
    {
        $c = $listing->consents()->where('recipe_version_id', $versionId)->whereNull('withdrawn_at')->latest()->first();

        return $c && collect($c->items ?? [])->isNotEmpty() && collect($c->items)->every(fn ($v) => $v === true || $v === 1 || $v === '1');
    }

    private function recordConsentLocked(RecipeMarketListing $listing, int $versionId, array $data, User $actor): RecipeMarketConsent
    {
        $items = collect($data)->except(['consent_version'])->all();

        return $listing->consents()->create(['recipe_version_id' => $versionId, 'consented_by' => $actor->id, 'consent_version' => $data['consent_version'] ?? '2026-09-14.v1', 'items' => $items, 'consented_at' => now()]);
    }

    private function rotateTokenLocked(RecipeMarketListing $listing): string
    {
        $token = Str::random(64);
        $listing->update(['link_token_hash' => hash('sha256', $token), 'link_token_issued_at' => now(), 'link_token_revoked_at' => null]);

        return $token;
    }
}
