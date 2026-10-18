<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['recipe_market_listing_id', 'user_id', 'favorite', 'rating', 'status', 'moderation_reason', 'moderated_by', 'moderated_at'])]
class RecipeMarketInteraction extends Model
{
    public function listing(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketListing::class, 'recipe_market_listing_id');
    }

    protected function casts(): array
    {
        return ['favorite' => 'boolean', 'rating' => 'integer', 'moderated_at' => 'datetime'];
    }
}
