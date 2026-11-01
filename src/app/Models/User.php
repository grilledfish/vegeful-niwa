<?php

namespace App\Models;

use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['login_id', 'display_name', 'email', 'password_hash', 'status', 'last_login_at'])]
#[Hidden(['password_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles');
    }

    public function recipeAcquisitions(): HasMany
    {
        return $this->hasMany(RecipeAcquisition::class);
    }

    public function marketProfile(): HasOne
    {
        return $this->hasOne(RecipeMarketProfile::class);
    }

    public function accountProfile(): HasOne
    {
        return $this->hasOne(UserAccountProfile::class);
    }

    public function recipeMarketReactions(): HasMany
    {
        return $this->hasMany(RecipeMarketReaction::class);
    }

    public function hasRole(string $code): bool
    {
        return $this->roles()->where('code', strtoupper($code))->exists();
    }

    /** @param array<int, string> $codes */
    public function hasAnyRole(array $codes): bool
    {
        return $this->roles()->whereIn('code', array_map('strtoupper', $codes))->exists();
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'status' => UserStatus::class,
            'last_login_at' => 'datetime',
        ];
    }
}
