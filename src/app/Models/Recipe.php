<?php

namespace App\Models;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use Database\Factories\RecipeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user): void {
            $query->where('type', RecipeType::Standard)->orWhere('owner_user_id', $user->id);
            if ($user->hasAnyRole(['ADMIN', 'OWNER'])) {
                $query->orWhere('type', RecipeType::My);
            }
        });
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when(isset($filters['type']), fn (Builder $query) => $query->where('type', $filters['type']))
            ->when(isset($filters['name']), fn (Builder $query) => $query->whereLike('name', '%'.$filters['name'].'%'));
    }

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
        return $this->hasOne(RecipeVersion::class)->where('status', RecipeVersionStatus::Active);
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
