<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['recipe_market_listing_id', 'user_id', 'body', 'status', 'hidden_reason', 'hidden_by', 'hidden_at'])]
class RecipeMarketComment extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(RecipeMarketCommentRevision::class);
    }

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }
}
