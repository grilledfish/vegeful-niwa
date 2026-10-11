<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Models\RecipeMarketListing;
use App\Models\RecipeMarketReaction;
use App\Services\RecipeMarketReactionService;
use Illuminate\Http\Request;

class RecipeMarketReactionController extends Controller
{
    public function __construct(private readonly RecipeMarketReactionService $service) {}

    public function favorite(Request $request, RecipeMarketListing $listing)
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        return $this->idempotent($request, IdempotencyOperation::MarketFavoriteUpdate, 'RECIPE_MARKET_REACTION', null, fn () => ['data' => $this->service->favorite($listing, $data['enabled'], $request->user())]);
    }

    public function rating(Request $request, RecipeMarketListing $listing)
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5']]);

        return $this->idempotent($request, IdempotencyOperation::MarketRatingUpdate, 'RECIPE_MARKET_REACTION', null, fn () => ['data' => $this->service->rate($listing, $data['rating'], $request->user())]);
    }

    public function cancelRating(Request $request, RecipeMarketListing $listing)
    {
        return $this->idempotent($request, IdempotencyOperation::MarketRatingCancel, 'RECIPE_MARKET_REACTION', null, fn () => ['data' => $this->service->cancelRating($listing, $request->user())]);
    }

    public function mine(Request $request)
    {
        return ['data' => $this->service->mine($request->user())->paginate(50)];
    }

    public function moderate(Request $request, RecipeMarketReaction $reaction)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:4000']]);

        return $this->idempotent($request, IdempotencyOperation::MarketReactionModerate, 'RECIPE_MARKET_REACTION', $reaction->id, fn () => ['data' => $this->service->moderate($reaction, $data['reason'], $request->user())]);
    }
}
