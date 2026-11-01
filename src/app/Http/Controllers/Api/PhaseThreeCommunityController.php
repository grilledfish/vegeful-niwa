<?php

namespace App\Http\Controllers\Api;

use App\Enums\IdempotencyOperation;
use App\Http\Controllers\Controller;
use App\Models\RecipeMarketComment;
use App\Models\RecipeMarketListing;
use App\Services\IdempotencyService;
use App\Services\PhaseThreeCommunityService;
use App\Services\RecipeRecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PhaseThreeCommunityController extends Controller
{
    public function __construct(private readonly PhaseThreeCommunityService $service, private readonly IdempotencyService $idempotency, private readonly RecipeRecommendationService $recommendations) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['keyword' => ['nullable', 'string', 'max:100'], 'tag' => ['nullable', 'string', 'max:50'], 'ingredient' => ['nullable', 'string', 'max:100'], 'author' => ['nullable', 'string', 'max:100'], 'sort' => ['nullable', 'in:newest,rating'], 'per_page' => ['nullable', 'integer', 'between:1,50']]);

        return response()->json($this->service->search($data));
    }

    public function show(string $identifier): JsonResponse
    {
        return response()->json($this->service->show($identifier));
    }

    public function favorites(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->service->favorites($request->user())]);
    }

    public function favorite(Request $request, RecipeMarketListing $listing): JsonResponse
    {
        $data = $request->validate(['favorite' => ['required', 'boolean']]);

        return response()->json($this->service->favorite($listing, $request->user(), $data['favorite']));
    }

    public function rate(Request $request, RecipeMarketListing $listing): JsonResponse
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5']]);

        return $this->idempotency->execute($request, IdempotencyOperation::StarRatingSave, 'RECIPE_MARKET_LISTING', $listing->id, fn () => response()->json($this->service->rate($listing, $request->user(), $data['rating'], (string) $request->header('Idempotency-Key'))));
    }

    public function cancelRating(Request $request, RecipeMarketListing $listing): JsonResponse
    {
        return $this->idempotency->execute($request, IdempotencyOperation::StarRatingCancel, 'RECIPE_MARKET_LISTING', $listing->id, fn () => response()->json($this->service->cancelRating($listing, $request->user(), (string) $request->header('Idempotency-Key'))));
    }

    public function ratePublic(Request $request, string $identifier): JsonResponse
    {
        return $this->rate($request, RecipeMarketListing::query()->where('public_identifier', $identifier)->firstOrFail());
    }

    public function cancelPublic(Request $request, string $identifier): JsonResponse
    {
        return $this->cancelRating($request, RecipeMarketListing::query()->where('public_identifier', $identifier)->firstOrFail());
    }

    public function rankings(Request $request): JsonResponse
    {
        $data = $request->validate(['period' => ['nullable', 'in:all_time,half_year'], 'year' => ['nullable', 'integer', 'between:2020,2100'], 'half' => ['nullable', 'integer', 'in:1,2']]);

        return response()->json($this->recommendations->rankings($data['period'] ?? 'all_time', $data['year'] ?? null, $data['half'] ?? null));
    }

    public function recommendations(Request $request): JsonResponse
    {
        return response()->json($this->recommendations->recommendations($request->user()));
    }

    public function comment(Request $request, RecipeMarketListing $listing): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        return response()->json($this->service->comment($listing, $request->user(), $data['body']), 201);
    }

    public function updateComment(Request $request, RecipeMarketComment $comment): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        return response()->json($this->service->updateComment($comment, $request->user(), $data['body']));
    }

    public function hideComment(Request $request, RecipeMarketComment $comment): JsonResponse
    {
        $this->service->hideComment($comment, $request->user());

        return response()->json(['status' => 'hidden']);
    }

    public function reportComment(Request $request, RecipeMarketComment $comment): JsonResponse
    {
        $data = $request->validate(['category' => ['required', 'string', 'max:50'], 'description' => ['required', 'string', 'max:1000']]);

        return response()->json($this->service->reportComment($comment, $request->user(), $data), 201);
    }

    public function moderateComment(Request $request, RecipeMarketComment $comment): JsonResponse
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER']), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->hideComment($comment, $request->user(), $data['reason'], true);

        return response()->json(['status' => 'hidden']);
    }
}
