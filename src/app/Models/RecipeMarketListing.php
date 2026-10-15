<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['recipe_id', 'recipe_version_id', 'owner_user_id', 'public_identifier', 'title', 'description', 'status', 'published_at', 'free_at', 'unpublished_at', 'legacy_public', 'link_token_hash', 'link_token_issued_at', 'link_token_revoked_at', 'status_reason'])]
#[Hidden(['link_token_hash', 'link_token_revoked_at'])]
class RecipeMarketListing extends Model
{
    protected static function booted(): void
    {
        static::creating(function (RecipeMarketListing $listing): void {
            $listing->public_identifier ??= (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'free_at' => 'datetime', 'unpublished_at' => 'datetime', 'link_token_issued_at' => 'datetime', 'link_token_revoked_at' => 'datetime', 'legacy_public' => 'boolean'];
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    public function recipeVersion(): BelongsTo
    {
        return $this->belongsTo(RecipeVersion::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(RecipeMarketReview::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(RecipeMarketConsent::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(RecipeMarketReport::class);
    }

    public function appeals(): HasMany
    {
        return $this->hasMany(RecipeMarketAppeal::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(RecipeMarketImage::class);
    }

    public function tags(): HasMany
    {
        return $this->hasMany(RecipeMarketListingTag::class)->orderBy('tag')->orderBy('id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(RecipeMarketReaction::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(RecipeMarketComment::class);
    }

    public function approvedReview(): HasMany
    {
        return $this->reviews()->where('status', 'APPROVED')->latestOfMany('submission_no');
    }
}
