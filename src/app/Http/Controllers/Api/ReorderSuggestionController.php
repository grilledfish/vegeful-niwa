<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderSuggestionRequest;
use App\Http\Resources\ReorderSuggestionResource;
use App\Services\ReorderSuggestionService;
use Illuminate\Support\Facades\Gate;

class ReorderSuggestionController extends Controller
{
    public function __construct(private readonly ReorderSuggestionService $service) {}

    public function summary(ReorderSuggestionRequest $request): ReorderSuggestionResource
    {
        Gate::authorize('viewReorderSuggestions');

        return new ReorderSuggestionResource($this->service->getSummary($request->validated()));
    }

    public function ingredients(ReorderSuggestionRequest $request): ReorderSuggestionResource
    {
        Gate::authorize('viewReorderSuggestions');

        return new ReorderSuggestionResource($this->service->getSuggestions($request->validated()));
    }
}
