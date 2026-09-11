<?php

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\RecipeAcquisition;
use App\Models\RecipeMarketListing;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RecipeMarketController extends Controller
{
    public function index()
    {
        return ['data' => RecipeMarketListing::query()->with(['recipe', 'recipeVersion'])->where('status', 'PUBLISHED')->latest('published_at')->paginate(20)];
    }

    public function show(RecipeMarketListing $listing)
    {
        if ($listing->status !== 'PUBLISHED') {
            abort(404);
        }

        return ['data' => $listing->load(['recipe', 'recipeVersion.items.ingredient'])];
    }

    public function store(Request $request)
    {
        $data = $request->validate(['recipe_id' => ['required', 'exists:recipes,id'], 'recipe_version_id' => ['required', 'exists:recipe_versions,id'], 'title' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string']]);
        $listing = RecipeMarketListing::query()->create($data + ['owner_user_id' => $request->user()->id, 'status' => 'DRAFT']);
        app(AuditLogService::class)->record(AuditAction::MarketListingCreate, 'RECIPE_MARKET_LISTING', $listing->id, [], $data, [], $request->user());

        return ['data' => $listing];
    }

    public function publish(Request $request, RecipeMarketListing $listing)
    {
        if ($listing->owner_user_id !== $request->user()->id && ! $request->user()->hasAnyRole(['ADMIN', 'OWNER'])) {
            abort(403);
        } $listing->update(['status' => 'PUBLISHED', 'published_at' => now(), 'unpublished_at' => null]);
        app(AuditLogService::class)->record(AuditAction::MarketListingPublish, 'RECIPE_MARKET_LISTING', $listing->id, [], ['status' => 'PUBLISHED'], [], $request->user());

        return ['data' => $listing];
    }

    public function acquire(Request $request, RecipeMarketListing $listing)
    {
        if ($listing->status !== 'PUBLISHED') {
            abort(404);
        }

        return DB::transaction(function () use ($request, $listing) {
            $existing = RecipeAcquisition::query()->firstOrCreate(['user_id' => $request->user()->id, 'recipe_market_listing_id' => $listing->id], ['recipe_id' => $listing->recipe_id, 'recipe_version_id' => $listing->recipe_version_id, 'acquired_at' => now()]);
            if ($existing->wasRecentlyCreated) {
                app(AuditLogService::class)->record(AuditAction::RecipeAcquire, 'RECIPE_ACQUISITION', $existing->id, [], ['listing_id' => $listing->id], ['points_used' => 0], $request->user());
            }

            return ['data' => $existing];
        });
    }

    public function mine(Request $request)
    {
        return ['data' => RecipeAcquisition::query()->with('listing')->where('user_id', $request->user()->id)->latest()->paginate(50)];
    }
}
