<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['recipe_market_listing_id', 'reporter_user_id', 'category', 'description', 'claimed_rights_holder', 'status', 'priority', 'assigned_to', 'investigation_result', 'action', 'resolved_at', 'resolved_by'])]
class RecipeMarketReport extends Model
{
    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketListing::class, 'recipe_market_listing_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(RecipeMarketReportAction::class);
    }
}
