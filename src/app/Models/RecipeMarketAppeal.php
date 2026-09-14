<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['recipe_market_listing_id', 'recipe_market_review_id', 'appellant_user_id', 'status', 'claim', 'materials', 'decided_by', 'decided_at', 'decision_reason'])]
class RecipeMarketAppeal extends Model
{
    protected function casts(): array
    {
        return ['materials' => 'array', 'decided_at' => 'datetime'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketListing::class, 'recipe_market_listing_id');
    }

    public function appellant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'appellant_user_id');
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketReview::class, 'recipe_market_review_id');
    }
}
