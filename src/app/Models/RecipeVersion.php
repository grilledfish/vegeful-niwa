<?php

namespace App\Models;

use App\Enums\RecipeVersionStatus;
use Database\Factories\RecipeVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['recipe_id', 'version_no', 'status', 'note', 'published_at', 'created_by'])]
class RecipeVersion extends Model
{
    /** @use HasFactory<RecipeVersionFactory> */
    use HasFactory;

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecipeVersionItem::class)->orderByRaw('sort_order IS NULL')->orderBy('sort_order')->orderBy('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    protected function casts(): array
    {
        return ['status' => RecipeVersionStatus::class, 'published_at' => 'datetime'];
    }
}
