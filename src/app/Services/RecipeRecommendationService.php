<?php

namespace App\Services;

use App\Models\RecipeMarketInteraction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RecipeRecommendationService
{
    public function __construct(private readonly RecipeMarketService $market) {}

    public function rankings(string $period = 'all_time', ?int $year = null, ?int $half = null): array
    {
        $ratings = $period === 'half_year' ? $this->halfYearRatings($year, $half) : $this->activeRatings();
        $grouped = $ratings->groupBy('recipe_market_listing_id');
        $ids = $grouped->keys();
        $listings = $this->market->publicQuery()->whereIn('id', $ids)->get()->keyBy('id');
        $rows = $grouped->map(function (Collection $items, int $id) use ($listings): ?array {
            $listing = $listings->get($id);
            if (! $listing) {
                return null;
            }
            $sum = $items->sum(fn ($row) => (int) $row->rating);
            $count = $items->count();

            return ['public_identifier' => $listing->public_identifier, 'title' => $listing->title, 'average_raw' => $sum / $count, 'average' => number_format($sum / $count, 2, '.', ''), 'count' => $count, 'published_at' => $listing->published_at?->toISOString(), 'listing_id' => $listing->id];
        })->filter()->sort(function (array $a, array $b): int {
            return ($b['average_raw'] <=> $a['average_raw']) ?: ($b['count'] <=> $a['count']) ?: strcmp((string) $b['published_at'], (string) $a['published_at']) ?: ($b['listing_id'] <=> $a['listing_id']);
        })->take(20)->values()->map(function (array $row, int $index): array {
            unset($row['average_raw'], $row['listing_id']);
            $row['rank'] = $index + 1;

            return $row;
        })->all();

        return ['period' => $period, 'year' => $period === 'half_year' ? $year : null, 'half' => $period === 'half_year' ? $half : null, 'generated_at' => now()->toISOString(), 'data' => $rows];
    }

    public function recommendations(User $user): array
    {
        $ratedIds = RecipeMarketInteraction::query()->where('user_id', $user->id)->whereNotNull('rating')->pluck('recipe_market_listing_id');
        $candidateQuery = $this->market->publicQuery()->where('owner_user_id', '!=', $user->id)->whereNotIn('id', $ratedIds);
        $model = DB::table('recipe_recommendation_models')->where('status', 'ACTIVE')->latest('generated_at')->first();
        $userRatings = $this->activeRatings()->where('user_id', $user->id);
        $predicted = collect();
        if ($model && $userRatings->count() >= 3) {
            $mean = $userRatings->avg('rating');
            $similarities = DB::table('recipe_item_similarities')->where('model_version', $model->model_version)->whereIn('similar_recipe_market_listing_id', $userRatings->pluck('recipe_market_listing_id'))->get()->groupBy('recipe_market_listing_id');
            foreach ($similarities as $candidateId => $links) {
                $usable = $links->map(function ($link) use ($userRatings) {
                    $rating = $userRatings->firstWhere('recipe_market_listing_id', $link->similar_recipe_market_listing_id);

                    return $rating ? ['similarity' => (float) $link->similarity, 'delta' => (int) $rating->rating] : null;
                })->filter();
                if ($usable->count() >= 2) {
                    $weight = $usable->sum('similarity');
                    $score = $mean + $usable->sum(fn ($row) => $row['similarity'] * ($row['delta'] - $mean)) / $weight;
                    $predicted->put((int) $candidateId, max(1, min(5, $score)));
                }
            }
        }
        $candidates = $candidateQuery->withCount(['interactions as rating_count' => fn (Builder $q) => $q->where('status', 'VISIBLE')->whereNotNull('rating')])->withAvg(['interactions as rating_average' => fn (Builder $q) => $q->where('status', 'VISIBLE')->whereNotNull('rating')], 'rating')->get();
        $ordered = $candidates->sort(function ($a, $b) use ($predicted): int {
            $ap = $predicted->get($a->id);
            $bp = $predicted->get($b->id);
            if ($ap !== null || $bp !== null) {
                return ($bp ?? -1) <=> ($ap ?? -1);
            }

            return ((float) $b->rating_average <=> (float) $a->rating_average) ?: ($b->rating_count <=> $a->rating_count) ?: ($b->published_at <=> $a->published_at) ?: ($b->id <=> $a->id);
        })->take(20)->values()->map(fn ($listing) => ['public_identifier' => $listing->public_identifier, 'title' => $listing->title, 'rating' => ['average' => $listing->rating_average === null ? null : number_format((float) $listing->rating_average, 2, '.', ''), 'count' => (int) $listing->rating_count], 'reason_code' => $predicted->has($listing->id) ? 'PERSONALIZED' : ($listing->rating_count ? 'HIGH_RATED' : 'NEW')])->all();

        return ['method' => $predicted->isNotEmpty() ? 'item_based_collaborative_filtering' : 'ranking_fallback', 'model_version' => $model?->model_version, 'generated_at' => now()->toISOString(), 'data' => $ordered];
    }

    public function rebuild(): string
    {
        $version = now()->format('YmdHisv');
        $ratings = $this->activeRatings();
        $means = $ratings->groupBy('user_id')->map->avg('rating');
        $byListing = $ratings->groupBy('recipe_market_listing_id');
        DB::transaction(function () use ($version, $means, $byListing): void {
            DB::table('recipe_recommendation_models')->where('status', 'ACTIVE')->update(['status' => 'SUPERSEDED', 'updated_at' => now()]);
            foreach ($byListing as $leftId => $leftRatings) {
                foreach ($byListing as $rightId => $rightRatings) {
                    if ($leftId === $rightId) {
                        continue;
                    }
                    $rightByUser = $rightRatings->keyBy('user_id');
                    $common = $leftRatings->filter(fn ($row) => $rightByUser->has($row->user_id));
                    if ($common->count() < 3) {
                        continue;
                    }
                    $numerator = $leftSq = $rightSq = 0.0;
                    foreach ($common as $left) {
                        $right = $rightByUser->get($left->user_id);
                        $a = $left->rating - $means[$left->user_id];
                        $b = $right->rating - $means[$left->user_id];
                        $numerator += $a * $b;
                        $leftSq += $a * $a;
                        $rightSq += $b * $b;
                    }
                    if ($numerator <= 0 || $leftSq == 0.0 || $rightSq == 0.0) {
                        continue;
                    }
                    $similarity = ($numerator / sqrt($leftSq * $rightSq)) * ($common->count() / ($common->count() + 10));
                    DB::table('recipe_item_similarities')->insert(['recipe_market_listing_id' => $leftId, 'similar_recipe_market_listing_id' => $rightId, 'similarity' => number_format($similarity, 8, '.', ''), 'common_raters' => $common->count(), 'model_version' => $version, 'generated_at' => now()]);
                }
            }
            DB::table('recipe_recommendation_models')->insert(['model_version' => $version, 'status' => 'ACTIVE', 'generated_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        });

        return $version;
    }

    private function activeRatings(): Collection
    {
        return DB::table('recipe_market_interactions')->join('users', 'users.id', '=', 'recipe_market_interactions.user_id')->where('recipe_market_interactions.status', 'VISIBLE')->whereNotNull('rating')->where('users.status', 'ACTIVE')->select('recipe_market_interactions.*')->get();
    }

    private function halfYearRatings(?int $year, ?int $half): Collection
    {
        $year ??= (int) now()->year;
        $half = in_array($half, [1, 2], true) ? $half : (now()->month <= 6 ? 1 : 2);
        $from = now()->setDate($year, $half === 1 ? 1 : 7, 1)->startOfDay();
        $to = $from->copy()->addMonths(6);

        return DB::table('recipe_rating_events')->join('users', 'users.id', '=', 'recipe_rating_events.user_id')->where('users.status', 'ACTIVE')->whereBetween('occurred_at', [$from, $to])->orderBy('occurred_at')->get()->groupBy(fn ($row) => $row->recipe_market_listing_id.'-'.$row->user_id)->map->last()->filter(fn ($row) => $row->status === 'VISIBLE' && $row->rating !== null)->values();
    }
}
