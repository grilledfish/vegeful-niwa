<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['recipe_market_listing_id', 'user_id', 'favorite', 'rating', 'rating_status', 'favorited_at', 'rated_at', 'rating_cancelled_at', 'moderation_reason', 'moderated_by', 'moderated_at'])]
class RecipeMarketReaction extends Model
{
    public function listing(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketListing::class, 'recipe_market_listing_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['favorite' => 'boolean', 'rating' => 'integer', 'favorited_at' => 'datetime', 'rated_at' => 'datetime', 'rating_cancelled_at' => 'datetime', 'moderated_at' => 'datetime'];
    }
}
