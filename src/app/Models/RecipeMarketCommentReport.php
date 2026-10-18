<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['recipe_market_comment_id', 'reporter_user_id', 'category', 'description', 'status', 'resolution_reason', 'resolved_by', 'resolved_at'])]
class RecipeMarketCommentReport extends Model
{
    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
