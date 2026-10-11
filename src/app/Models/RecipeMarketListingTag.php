<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['recipe_market_listing_id', 'tag'])]
class RecipeMarketListingTag extends Model
{
    public function listing(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketListing::class, 'recipe_market_listing_id');
    }
}
