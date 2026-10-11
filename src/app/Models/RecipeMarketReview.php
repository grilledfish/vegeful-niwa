<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['recipe_market_listing_id', 'recipe_version_id', 'applicant_user_id', 'status', 'submission_no', 'submitted_at', 'reviewed_by', 'reviewed_at', 'reason', 'checklist'])]
class RecipeMarketReview extends Model
{
    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'checklist' => 'array'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketListing::class, 'recipe_market_listing_id');
    }

    public function recipeVersion(): BelongsTo
    {
        return $this->belongsTo(RecipeVersion::class);
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
