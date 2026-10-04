<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecipeMarketComment;
use App\Models\RecipeMarketCommentReport;
use App\Models\RecipeMarketListing;
use App\Services\RecipeMarketCommentService;
use Illuminate\Http\Request;

class RecipeMarketCommentController extends Controller
{
    public function __construct(private readonly RecipeMarketCommentService $service)
    {
    }

    public function store(Request $request, RecipeMarketListing $listing)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        return ['data' => $this->service->create($listing, $data['body'], $request->user())];
    }

    public function update(Request $request, RecipeMarketComment $comment)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        return ['data' => $this->service->update($comment, $data['body'], $request->user())];
    }

    public function hide(Request $request, RecipeMarketComment $comment)
    {
        return ['data' => $this->service->hide($comment, null, $request->user())];
    }

    public function moderate(Request $request, RecipeMarketComment $comment)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:4000']]);

        return ['data' => $this->service->hide($comment, $data['reason'], $request->user(), true)];
    }

    public function report(Request $request, RecipeMarketComment $comment)
    {
        $data = $request->validate(['category' => ['required', 'in:CONTACT,CARD,TOKEN,HEALTH_CLAIM,ABUSE,OTHER'], 'description' => ['required', 'string', 'max:5000']]);

        return ['data' => $this->service->report($comment, $data, $request->user())];
    }

    public function resolve(Request $request, RecipeMarketCommentReport $report)
    {
        $data = $request->validate(['status' => ['required', 'in:RESOLVED,REJECTED,DUPLICATE'], 'reason' => ['required', 'string', 'max:4000']]);

        return ['data' => $this->service->resolve($report, $data['status'], $data['reason'], $request->user())];
    }
}
