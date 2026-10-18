<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecipeMarketComment;
use App\Models\RecipeMarketListing;
use App\Services\PhaseThreeCommunityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PhaseThreeCommunityController extends Controller
{
    public function __construct(private readonly PhaseThreeCommunityService $service) {}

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

        return response()->json($this->service->rate($listing, $request->user(), $data['rating']));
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
