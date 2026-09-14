<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['recipe_market_report_id', 'actor_user_id', 'from_status', 'to_status', 'note', 'created_at'])]
class RecipeMarketReportAction extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(RecipeMarketReport::class, 'recipe_market_report_id');
    }
}
