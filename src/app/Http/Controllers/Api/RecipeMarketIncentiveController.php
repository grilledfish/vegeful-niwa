<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Models\RecipeMarketListing;
use App\Services\RecipeForkService;
use App\Services\RecipeVoteService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecipeMarketIncentiveController extends Controller
{
    public function __construct(
        private readonly RecipeForkService $forks,
        private readonly RecipeVoteService $votes,
    ) {}

    public function forkQuote(Request $request, RecipeMarketListing $listing): array
    {
        return ['data' => $this->forks->quote($listing, $request->user())];
    }

    public function fork(Request $request, RecipeMarketListing $listing): Response
    {
        return $this->idempotent($request, IdempotencyOperation::MarketRecipeFork, 'RECIPE_MARKET_LISTING', $listing->id, fn () => response()->json(['data' => $this->forks->fork($listing, $request->user())], 201));
    }

    public function manualVote(Request $request, RecipeMarketListing $listing): Response
    {
        return $this->idempotent($request, IdempotencyOperation::MarketManualVote, 'RECIPE_MARKET_LISTING', $listing->id, fn () => response()->json(['data' => $this->votes->manualVote($listing, $request->user())], 201));
    }
}
