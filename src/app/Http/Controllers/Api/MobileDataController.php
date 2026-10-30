<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Models\PointTransaction;
use App\Models\ProductRecipeOffering;
use App\Models\RecipeAcquisition;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVote;
use App\Models\Store;
use App\Services\PointService;
use App\Services\RecipeMarketService;
use App\Services\RecipeVoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileDataController extends Controller
{
    public function __construct(private readonly RecipeMarketService $market, private readonly RecipeVoteService $votes) {}

    public function listings(): JsonResponse
    {
        return response()->json(['data' => $this->market->publicQuery()->limit(100)->get()->map(fn ($listing) => $this->listing($listing))]);
    }

    public function listingByPublicId(string $publicId): JsonResponse
    {
        $listing = $this->market->publicQuery()->where('public_identifier', $publicId)->firstOrFail();

        return response()->json(['data' => $this->listing($listing, true)]);
    }

    public function myListings(Request $request): JsonResponse
    {
        $rows = RecipeMarketListing::query()->with(['recipe', 'recipeVersion', 'owner'])->where('owner_user_id', $request->user()->id)->latest()->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($listing) => $this->listing($listing))]);
    }

    public function acquisitions(Request $request): JsonResponse
    {
        $rows = RecipeAcquisition::query()->where('user_id', $request->user()->id)->latest()->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($row) => ['id' => (string) $row->id, 'listing_id' => (string) $row->recipe_market_listing_id, 'recipe_id' => (string) $row->recipe_id, 'recipe_version_id' => (string) $row->recipe_version_id, 'snapshot' => $row->market_snapshot, 'acquired_at' => $row->acquired_at?->toISOString()])]);
    }

    public function acquire(Request $request, string $publicId)
    {
        $listing = $this->market->publicQuery()->where('public_identifier', $publicId)->firstOrFail();

        return $this->idempotent($request, IdempotencyOperation::MobileRecipeAcquire, 'RECIPE_MARKET_LISTING', $listing->id, fn () => response()->json(['data' => $this->market->acquire($listing, $request->user())]));
    }

    public function catalog(Request $request): JsonResponse
    {
        $request->validate(['store_id' => ['required', 'integer', 'exists:stores,id']]);
        $rows = ProductRecipeOffering::query()->with(['product', 'listing.owner.marketProfile', 'recipeVersion'])->where('store_id', $request->integer('store_id'))->where('active', true)
            ->whereHas('store', fn ($q) => $q->where('active', true))->whereHas('product', fn ($q) => $q->where('active', true))
            ->whereHas('listing', fn ($q) => $q->whereIn('status', ['PUBLIC', 'PUBLISHED'])->whereHas('owner', fn ($owner) => $owner->where('status', 'ACTIVE')))->orderBy('id')->get();

        return response()->json(['data' => $rows->map(fn ($row) => ['id' => (string) $row->id, 'store_id' => (string) $row->store_id, 'product' => ['id' => (string) $row->product_id, 'name' => $row->product->name, 'price' => $row->product->selling_price, 'tax_rate' => $row->product->tax_rate], 'listing' => $this->listing($row->listing), 'recipe_version_id' => (string) $row->recipe_version_id])]);
    }

    public function stores(): JsonResponse
    {
        return response()->json(['data' => Store::query()->where('active', true)->orderBy('id')->get()->map(fn ($store) => ['id' => (string) $store->id, 'code' => $store->code, 'name' => $store->name])]);
    }

    public function pointBalance(Request $request): JsonResponse
    {
        return response()->json(['data' => ['balance' => app(PointService::class)->balance($request->user())]]);
    }

    public function pointTransactions(Request $request): JsonResponse
    {
        $rows = PointTransaction::query()->where('user_id', $request->user()->id)->latest()->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($row) => ['id' => (string) $row->id, 'type' => $row->type->value, 'points' => $row->points, 'description' => $row->description, 'created_at' => $row->created_at?->utc()->toISOString()])]);
    }

    public function vote(Request $request, string $publicId)
    {
        $listing = $this->market->publicQuery()->where('public_identifier', $publicId)->firstOrFail();

        return $this->idempotent($request, IdempotencyOperation::MobileRecipeVote, 'RECIPE_MARKET_LISTING', $listing->id, fn () => response()->json(['data' => $this->votes->vote($listing, $request->user())], 201));
    }

    public function rankings(): JsonResponse
    {
        $from = now('Asia/Tokyo')->month <= 6 ? now('Asia/Tokyo')->startOfYear() : now('Asia/Tokyo')->month(7)->startOfMonth();
        $counts = RecipeVote::query()->selectRaw('vote_subject_id, COUNT(*) AS votes')->where('status', 'VALID')->where('voted_at', '>=', $from->utc())->groupBy('vote_subject_id')->orderByDesc('votes')->orderBy('vote_subject_id')->limit(50)->get();

        return response()->json(['data' => $counts->values()->map(fn ($row, $index) => ['rank' => $index + 1, 'vote_subject_id' => (string) $row->vote_subject_id, 'votes' => (int) $row->votes]), 'period' => ['from' => $from->toDateString(), 'timezone' => 'Asia/Tokyo']]);
    }

    private function listing(RecipeMarketListing $listing, bool $detail = false): array
    {
        $listing->loadMissing(['recipe', 'recipeVersion.items.ingredient', 'owner.marketProfile']);
        $data = ['id' => (string) $listing->id, 'public_id' => (string) $listing->public_identifier, 'title' => $listing->title, 'description' => $listing->description, 'recipe_id' => (string) $listing->recipe_id, 'recipe_version_id' => (string) $listing->recipe_version_id, 'author' => ['id' => (string) $listing->owner_user_id, 'display_name' => $listing->owner?->marketProfile?->display_name ?? $listing->owner?->display_name], 'published_at' => $listing->published_at?->toISOString()];
        if ($detail) {
            $data['recipe'] = $this->market->snapshotForListing($listing)['recipe'];
        }

        return $data;
    }
}
