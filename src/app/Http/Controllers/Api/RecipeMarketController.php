<?php

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Models\Recipe;
use App\Models\RecipeAcquisition;
use App\Models\RecipeMarketListing;
use App\Services\AuditLogService;
use App\Services\RecipeMarketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RecipeMarketController extends Controller
{
    public function __construct(private readonly RecipeMarketService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', RecipeMarketListing::class);
        $input = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ['data' => $this->service->publicQuery()->paginate($input['per_page'] ?? 20)->through(fn (RecipeMarketListing $listing) => $this->publicData($listing))];
    }

    public function show(RecipeMarketListing $listing)
    {
        if (! $this->service->publicQuery()->whereKey($listing->id)->exists()) {
            abort(404);
        }

        return ['data' => $this->publicData($this->service->publicQuery()->findOrFail($listing->id))];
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
        $data = $request->validate(['recipe_version_id' => ['required', 'integer', 'exists:recipe_versions,id'], 'title' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:10000']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingCreate, 'RECIPE_MARKET_LISTING', null, fn () => ['data' => $this->service->create($data + ['recipe_id' => $recipe->id], $request->user())]);
    }

    public function update(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('update', $listing);
        $data = $request->validate(['recipe_id' => ['sometimes', 'integer', 'exists:recipes,id'], 'recipe_version_id' => ['sometimes', 'integer', 'exists:recipe_versions,id'], 'title' => ['sometimes', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:10000']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingUpdate, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->update($listing, $data, $request->user())]);
    }

    public function submit(Request $request, RecipeMarketListing $listing)
    {
        Gate::authorize('submit', $listing);
        $data = $request->validate(['allergen_declared' => ['required', 'boolean'], 'health_claims_checked' => ['required', 'boolean'], 'rights_confirmed' => ['required', 'accepted'], 'store_use_consent' => ['required', 'accepted'], 'image_rights_confirmed' => ['required', 'accepted']]);

        return $this->idempotent($request, IdempotencyOperation::MarketListingSubmit, 'RECIPE_MARKET_LISTING', $listing->id, fn () => ['data' => $this->service->submit($listing, $data, $request->user())]);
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

        return DB::transaction(function () use ($request, $listing) {
            $listing = $this->service->publicQuery()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $acquisition = RecipeAcquisition::query()->firstOrCreate(
                ['user_id' => $request->user()->id, 'recipe_market_listing_id' => $listing->id],
                ['recipe_id' => $listing->recipe_id, 'recipe_version_id' => $listing->recipe_version_id, 'acquired_at' => now()],
            );
            if ($acquisition->wasRecentlyCreated) {
                app(AuditLogService::class)->record(AuditAction::RecipeAcquire, 'RECIPE_ACQUISITION', $acquisition->id, [], ['listing_id' => $listing->id], ['points_used' => 0], $request->user());
            }

            return ['data' => $acquisition];
        });
    }

    public function mine(Request $request)
    {
        return ['data' => $request->user()->recipeAcquisitions()->with('listing')->latest()->paginate(50)];
    }

    private function publicData(RecipeMarketListing $listing): array
    {
        return [
            'id' => $listing->id,
            'status' => $listing->status,
            'title' => $listing->title,
            'description' => $listing->description,
            'published_at' => $listing->published_at,
            'recipe' => $listing->recipe ? ['id' => $listing->recipe->id, 'name' => $listing->recipe->name, 'description' => $listing->recipe->description] : null,
            'recipe_version' => $listing->recipeVersion ? ['id' => $listing->recipeVersion->id, 'version_no' => $listing->recipeVersion->version_no, 'items' => $listing->recipeVersion->items->map(fn ($item) => ['ingredient_id' => $item->ingredient_id, 'ingredient_name' => $item->ingredient?->name, 'quantity' => $item->quantity, 'unit' => $item->unit ?? null])->values()] : null,
            'owner' => $listing->owner ? ['display_name' => $listing->owner->display_name] : null,
        ];
    }
}
