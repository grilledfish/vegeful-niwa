<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['recipe_market_comment_id', 'edited_by', 'previous_body', 'edited_at'])]
class RecipeMarketCommentEdit extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }
}
