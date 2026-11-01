<?php

use App\Services\RecipeRecommendationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('recommendations:rebuild', function (): void {
    $version = app(RecipeRecommendationService::class)->rebuild();
    $this->info("Recommendation model {$version} activated.");
})->purpose('Rebuild recipe item similarities');

Schedule::command('recommendations:rebuild')->dailyAt('03:00')->timezone('Asia/Tokyo')->withoutOverlapping();
