<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['recipe_market_comment_report_id', 'actor_user_id', 'from_status', 'to_status', 'reason', 'created_at'])]
class RecipeMarketCommentReportAction extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
