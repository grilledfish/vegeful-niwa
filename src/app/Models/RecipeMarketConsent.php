<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['recipe_market_listing_id', 'recipe_version_id', 'consented_by', 'consent_version', 'items', 'consented_at', 'withdrawn_at', 'withdrawn_by', 'withdrawal_reason'])]
class RecipeMarketConsent extends Model
{
    protected function casts(): array
    {
        return ['items' => 'array', 'consented_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketListing::class, 'recipe_market_listing_id');
    }

    public function recipeVersion(): BelongsTo
    {
        return $this->belongsTo(RecipeVersion::class);
    }
}
