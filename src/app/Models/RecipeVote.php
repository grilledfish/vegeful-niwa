<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['vote_subject_id', 'recipe_market_listing_id', 'voter_user_id', 'author_user_id', 'recipe_kind', 'status', 'voted_at', 'voter_point_transaction_id', 'author_point_transaction_id'])]
class RecipeVote extends Model
{
    protected function casts(): array
    {
        return ['voted_at' => 'datetime'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketListing::class, 'recipe_market_listing_id');
    }

    public function voter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voter_user_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }
}
