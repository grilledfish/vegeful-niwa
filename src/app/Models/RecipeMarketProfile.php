<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'display_name', 'bio', 'icon_identifier', 'status', 'status_changed_at', 'status_changed_by', 'status_reason'])]
class RecipeMarketProfile extends Model
{
    protected function casts(): array
    {
        return ['status_changed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
