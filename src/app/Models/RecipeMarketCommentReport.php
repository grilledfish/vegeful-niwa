<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['recipe_market_comment_id', 'reporter_user_id', 'category', 'description', 'status', 'resolved_by', 'resolved_at', 'resolution_reason'])]
class RecipeMarketCommentReport extends Model
{
    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketComment::class);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(RecipeMarketCommentReportAction::class);
    }
}
