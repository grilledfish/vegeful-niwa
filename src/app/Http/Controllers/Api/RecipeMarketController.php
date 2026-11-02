<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Models\Recipe;
use App\Models\RecipeMarketAppeal;
use App\Models\RecipeMarketImage;
use App\Models\RecipeMarketListing;
use App\Models\RecipeMarketReport;
use App\Services\RecipeMarketImageService;
use App\Services\RecipeMarketService;
use App\Services\RecipePurchaseVerificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;

class RecipeMarketController extends Controller
{
    public function __construct(
        private readonly RecipeMarketService $service,
        private readonly RecipeMarketImageService $images,
        private readonly RecipePurchaseVerificationService $purchases,
    ) {}

    public function index(Request $request)
    {
        $input = $request->validate([
            'keyword' => ['sometimes', 'string', 'max:160'],
            'tag' => ['sometimes', 'string', 'max:50'],
            'ingredient' => ['sometimes', 'string', 'max:120'],
            'author' => ['sometimes', 'string', 'max:100'],
            'sort' => ['sometimes', 'in:newest,rating'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return ['data' => $this->service->publicSearch($input)->paginate($input['per_page'] ?? 20)->withQueryString()->through(fn (RecipeMarketListing $listing) => $this->publicData($listing))];
    }

    public function show(string $listing)
    {
        $listing = $this->service->publicQuery()->where('public_identifier', $listing)->firstOrFail();

        return ['data' => $this->publicData($listing)];
    }

    public function showByToken(string $token)
    {
        $listing = $this->service->findByToken($token);
        if (! $listing) {
            abort(404);
        }

        return ['data' => $this->publicData($listing)];
    }

    public function store(Request $request, Recipe $recipe)
    {
        Gate::authorize('create', RecipeMarketListing::class);
        $data = $request->validate(['recipe_version_id' => ['required', 'integer', 'exists:recipe_versions,id'], 'title' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:10000'], 'tags' => ['sometimes', 'array', 'max:10'], 'tags.*' => ['string', 'max:50']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingCreate, 'RECIPE_MARKET_LISTING', null, fn () => ['data' => $this->service->create($data + ['recipe_id' => $recipe->id], $request->user())]);
    }

    public function update(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('update', $listing);
        $data = $request->validate(['recipe_id' => ['sometimes', 'integer', 'exists:recipes,id'], 'recipe_version_id' => ['sometimes', 'integer', 'exists:recipe_versions,id'], 'title' => ['sometimes', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:10000'], 'tags' => ['sometimes', 'array', 'max:10'], 'tags.*' => ['string', 'max:50']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingUpdate, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->update($listing, $data, $request->user())]);
    }

    public function submit(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('submit', $listing);
        $data = $request->validate(['allergen_declared' => ['required', 'boolean'], 'health_claims_checked' => ['required', 'boolean'], 'rights_confirmed' => ['required', 'accepted'], 'store_use_consent' => ['required', 'accepted'], 'image_rights_confirmed' => ['required', 'accepted']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingSubmit, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->submit($listing, $data, $request->user())]);
    }

    public function storeConsent(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('submit', $listing);
        $data = $request->validate(['consent_version' => ['required', 'string', 'max:50'], 'items' => ['required', 'array'], 'items.*' => ['boolean']]);

        return $this->idempotent($request, IdempotencyOperation::MarketConsent, 'RECIPE_MARKET_CONSENT', $listing->id, fn () => ['data' => $this->service->recordConsent($listing, $data['items'] + ['consent_version' => $data['consent_version']], $request->user())]);
    }

    public function consents(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('view', $listing);

        return ['data' => $this->service->consents($listing, $request->user())];
    }

    public function profile(Request $request)
    {
        $data = $request->validate(['display_name' => ['required', 'string', 'max:100'], 'bio' => ['nullable', 'string', 'max:2000'], 'icon_identifier' => ['nullable', 'string', 'max:255']]);

        return $this->idempotent($request, IdempotencyOperation::MarketConsent, 'RECIPE_MARKET_PROFILE', $request->user()->id, function () use ($data, $request) {
            $this->service->updateProfile($data, $request->user());

            return ['data' => $this->service->myProfile($request->user())];
        });
    }

    public function myProfile(Request $request)
    {
        return ['data' => $this->service->myProfile($request->user())];
    }

    public function profileStatus(Request $request)
    {
        $data = $request->validate(['status' => ['required', 'in:ACTIVE,SUSPENDED,DISABLED,DELETED,WITHDRAWN'], 'reason' => ['required', 'string', 'max:4000']]);

        return $this->idempotent($request, IdempotencyOperation::MarketConsent, 'RECIPE_MARKET_PROFILE', $request->user()->id, fn () => ['data' => $this->service->changeProfileStatus($data['status'], $data['reason'], $request->user())]);
    }

    public function storeImage(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('uploadImage', $listing);
        $request->validate(['image' => ['required', 'file', 'max:10240']]);

        return $this->idempotent($request, IdempotencyOperation::MarketImageUpload, 'RECIPE_MARKET_IMAGE', $listing->id, fn () => ['data' => $this->images->uploadListing($listing, $request->file('image'), $request->user())]);
    }

    public function listingImages(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('viewImage', $listing);

        return ['data' => $this->images->listingImages($listing, $request->user())];
    }

    public function updateImage(Request $request, RecipeMarketImage $image)
    {
        Gate::authorize('updateImage', $image);
        $data = $request->validate(['sort_order' => ['sometimes', 'integer', 'min:0', 'max:4'], 'is_primary' => ['sometimes', 'boolean']]);

        return $this->idempotent($request, IdempotencyOperation::MarketImageUpdate, 'RECIPE_MARKET_IMAGE', $image->id, fn () => ['data' => $this->images->update($image, $data, $request->user())]);
    }

    public function deleteImage(Request $request, RecipeMarketImage $image)
    {
        Gate::authorize('deleteImage', $image);

        return $this->idempotent($request, IdempotencyOperation::MarketImageDelete, 'RECIPE_MARKET_IMAGE', $image->id, fn () => ['data' => $this->images->revoke($image, $request->user())]);
    }

    public function imageUrl(Request $request, RecipeMarketImage $image)
    {
        Gate::authorize('issueImageUrl', $image);
        $data = $request->validate(['variant' => ['sometimes', 'in:display,thumbnail']]);

        return ['data' => ['url' => $this->images->issueUrl($image, $data['variant'] ?? 'display'), 'expires_in' => 300]];
    }

    public function publicImageUrl(Request $request, RecipeMarketImage $image)
    {
        Gate::authorize('issueImageUrl', $image);
        $data = $request->validate(['variant' => ['sometimes', 'in:display,thumbnail']]);

        return ['data' => ['url' => $this->images->issueUrl($image, $data['variant'] ?? 'display'), 'expires_in' => 300]];
    }

    public function streamImage(Request $request, RecipeMarketImage $image, string $variant)
    {
        return $this->images->stream($image, $variant);
    }

    public function storeProfileImage(Request $request)
    {
        $request->validate(['image' => ['required', 'file', 'max:10240']]);

        return $this->idempotent($request, IdempotencyOperation::MarketProfileImageUpload, 'RECIPE_MARKET_PROFILE', $request->user()->id, fn () => ['data' => $this->images->uploadProfile($request->file('image'), $request->user())]);
    }

    public function storeReport(Request $request, RecipeMarketListing $listing)
    {
        $data = $request->validate(['category' => ['required', 'in:RIGHTS,FOOD_SAFETY,ALLERGEN,HEALTH_CLAIM,ABUSE,IMPERSONATION,OTHER'], 'description' => ['required', 'string', 'max:10000'], 'claimed_rights_holder' => ['nullable', 'string', 'max:500'], 'priority' => ['sometimes', 'in:NORMAL,HIGH,URGENT']]);

        return $this->idempotent($request, IdempotencyOperation::MarketReport, 'RECIPE_MARKET_REPORT', null, fn () => ['data' => $this->service->report($listing, $data, $request->user())]);
    }

    public function reports(Request $request)
    {
        Gate::authorize('marketOperate', RecipeMarketListing::class);
        $data = $request->validate(['status' => ['sometimes', 'in:OPEN,UNDER_REVIEW,ACTION_REQUIRED,RESOLVED,REJECTED,DUPLICATE']]);

        return ['data' => $this->service->reports($data)->paginate(50)];
    }

    public function resolveReport(Request $request, RecipeMarketReport $report)
    {
        Gate::authorize('marketOperate', RecipeMarketListing::class);
        $data = $request->validate(['status' => ['required', 'in:UNDER_REVIEW,ACTION_REQUIRED,RESOLVED,REJECTED,DUPLICATE'], 'assigned_to' => ['nullable', 'integer', 'exists:users,id'], 'investigation_result' => ['nullable', 'string', 'max:10000'], 'action' => ['nullable', 'string', 'max:4000'], 'note' => ['nullable', 'string', 'max:4000']]);

        return $this->idempotent($request, IdempotencyOperation::MarketReportResolve, 'RECIPE_MARKET_REPORT', $report->id, fn () => ['data' => $this->service->resolveReport($report, $data, $request->user())]);
    }

    public function storeAppeal(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('submit', $listing);
        $data = $request->validate(['claim' => ['required', 'string', 'max:10000'], 'materials' => ['nullable', 'array']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingAppeal, 'RECIPE_MARKET_APPEAL', null, fn () => ['data' => $this->service->appeal($listing, $data, $request->user())]);
    }

    public function reviewAppeal(Request $request, RecipeMarketAppeal $appeal)
    {
        Gate::authorize('marketOperate', RecipeMarketListing::class);
        $data = $request->validate(['status' => ['required', 'in:ACCEPTED,PARTIALLY_ACCEPTED,REJECTED,WITHDRAWN'], 'reason' => ['required', 'string', 'max:4000']]);

        return $this->idempotent($request, IdempotencyOperation::MarketAppealReview, 'RECIPE_MARKET_APPEAL', $appeal->id, fn () => ['data' => $this->service->reviewAppeal($appeal, $data, $request->user())]);
    }

    public function reopen(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('publish', $listing);

        return $this->idempotent($request, IdempotencyOperation::MarketListingReopen, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->reopen($listing, $request->user())]);
    }

    public function review(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('review', $listing);
        $data = $request->validate(['status' => ['required', 'in:APPROVED,RETURNED,REJECTED'], 'reason' => ['nullable', 'string', 'max:4000'], 'checklist' => ['sometimes', 'array']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingReview, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->review($listing, $data, $request->user())]);
    }

    public function publish(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('publish', $listing);
        $data = $request->validate(['status' => ['sometimes', 'in:LINK,PUBLIC']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingPublish, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->publish($listing, $data['status'] ?? 'PUBLIC', $request->user())]);
    }

    public function unpublish(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('unpublish', $listing);
        $data = $request->validate(['status' => ['sometimes', 'in:LINK,PRIVATE']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingUnpublish, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->unpublish($listing, $data['status'] ?? 'PRIVATE', $request->user())]);
    }

    public function suspend(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('suspend', $listing);
        $data = $request->validate(['reason' => ['required', 'string', 'max:4000']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingSuspend, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->suspend($listing, $data['reason'], $request->user())]);
    }

    public function archive(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('archive', $listing);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:4000']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingArchive, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->archive($listing, (string) ($data['reason'] ?? ''), $request->user())]);
    }

    public function rotateToken(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('publish', $listing);

        return $this->idempotent($request, IdempotencyOperation::MarketListingTokenRotate, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->rotateToken($listing, $request->user())]);
    }

    public function acquire(Request $request, RecipeMarketListing $listing)
    {
        if (! $this->service->publicQuery()->whereKey($listing->id)->exists()) {
            abort(404);
        }

        return ['data' => $this->service->acquire($listing, $request->user())];
    }

    public function mine(Request $request)
    {
        return ['data' => $request->user()->recipeAcquisitions()->with('listing')->latest()->paginate(50)];
    }

    private function publicData(RecipeMarketListing $listing): array
    {
        $ratings = $listing->relationLoaded('reactions') ? $listing->reactions->pluck('rating')->filter(fn ($rating) => $rating !== null) : collect();
        $count = $ratings->count();
        $average = $count > 0 ? bcdiv((string) $ratings->sum(), (string) $count, 2) : null;
        $distribution = collect(range(1, 5))->mapWithKeys(fn (int $rating): array => [(string) $rating => $ratings->filter(fn (int $value): bool => $value === $rating)->count()])->all();
        $voteCount = (int) DB::table('recipe_vote_events')->where('recipe_market_listing_id', $listing->id)->sum('value');
        $viewerId = auth()->id();

        return [
            'id' => $listing->id,
            'public_identifier' => $listing->public_identifier,
            'status' => $listing->status,
            'title' => $listing->title,
            'description' => $listing->description,
            'published_at' => $listing->published_at,
            'fork' => [
                'cost' => $listing->free_at === null ? 5 : 0,
                'author_incentive' => $listing->free_at === null ? 5 : 0,
                'free_at' => $listing->free_at,
            ],
            'votes' => [
                'count' => $voteCount,
                'manual_voted' => $viewerId !== null && DB::table('manual_votes')->where('user_id', $viewerId)->where('recipe_market_listing_id', $listing->id)->exists(),
            ],
            'recipe' => $listing->recipe ? ['id' => $listing->recipe->id, 'name' => $listing->recipe->name, 'description' => $listing->recipe->description] : null,
            'recipe_version' => $listing->recipeVersion ? ['id' => $listing->recipeVersion->id, 'version_no' => $listing->recipeVersion->version_no, 'items' => $listing->recipeVersion->items->map(fn ($item) => ['ingredient_id' => $item->ingredient_id, 'ingredient_name' => $item->ingredient?->name, 'quantity' => $item->quantity, 'unit' => $item->unit ?? null])->values()] : null,
            'owner' => $listing->owner ? ['display_name' => $listing->owner->marketProfile?->display_name ?? $listing->owner->display_name, 'bio' => $listing->owner->marketProfile?->bio, 'icon_identifier' => $listing->owner->marketProfile?->icon_identifier, 'listing_count' => RecipeMarketListing::query()->where('owner_user_id', $listing->owner->id)->where('status', 'PUBLIC')->count()] : null,
            'tags' => $listing->relationLoaded('tags') ? $listing->tags->pluck('tag')->values() : [],
            'is_acquired' => $this->purchases->hasCompletedPaidPurchase($listing, $viewerId),
            'rating' => ['average' => $average, 'count' => $count, 'distribution' => $distribution],
            'comments' => $listing->relationLoaded('comments') ? $listing->comments->map(fn ($comment) => ['id' => $comment->id, 'body' => $comment->body, 'author' => $comment->user?->marketProfile?->display_name ?? $comment->user?->display_name, 'created_at' => $comment->created_at, 'updated_at' => $comment->updated_at])->values() : [],
            'images' => $listing->relationLoaded('images') ? $listing->images->map(fn (RecipeMarketImage $image) => ['public_identifier' => $image->public_identifier, 'is_primary' => $image->is_primary, 'sort_order' => $image->sort_order, 'url' => URL::temporarySignedRoute('recipe-market.image.file', now()->addMinutes(5), ['image' => $image->id, 'variant' => 'display']), 'thumbnail_url' => URL::temporarySignedRoute('recipe-market.image.file', now()->addMinutes(5), ['image' => $image->id, 'variant' => 'thumbnail'])])->values() : [],
        ];
    }
}
