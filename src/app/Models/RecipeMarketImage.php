<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['recipe_market_listing_id', 'user_id', 'image_role', 'storage_key', 'thumbnail_storage_key', 'public_identifier', 'status', 'original_mime', 'mime', 'original_size', 'size', 'width', 'height', 'sha256', 'rejection_reason', 'sort_order', 'is_primary', 'uploaded_at', 'processed_at', 'revoked_at'])]
class RecipeMarketImage extends Model
{
    protected function casts(): array
    {
        return ['original_size' => 'integer', 'size' => 'integer', 'width' => 'integer', 'height' => 'integer', 'sort_order' => 'integer', 'is_primary' => 'boolean', 'uploaded_at' => 'datetime', 'processed_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketListing::class, 'recipe_market_listing_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
