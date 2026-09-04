<?php

namespace App\Models;

use App\Enums\RecipeType;
use Database\Factories\RecipeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['name', 'description', 'type', 'owner_user_id', 'created_by'])]
class Recipe extends Model
{
    /** @use HasFactory<RecipeFactory> */
    use HasFactory;

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(RecipeVersion::class);
    }

    public function activeVersion(): HasOne
    {
        return $this->hasOne(RecipeVersion::class)->where('status', 'ACTIVE');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'standard_recipe_id');
    }

    protected function casts(): array
    {
        return ['type' => RecipeType::class];
    }
}
