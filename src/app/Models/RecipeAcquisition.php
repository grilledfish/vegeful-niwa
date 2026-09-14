<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'recipe_market_listing_id', 'recipe_id', 'recipe_version_id', 'acquired_at', 'snapshot_version', 'market_snapshot'])] class RecipeAcquisition extends Model
{
    protected function casts(): array
    {
        return ['acquired_at' => 'datetime', 'market_snapshot' => 'array'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketListing::class, 'recipe_market_listing_id');
    }
}
