<?php

namespace App\Models;

use App\Enums\OrderRecommendationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['business_date', 'observed_at', 'weather_code', 'weather_note', 'status', 'created_by', 'approved_by', 'approved_at', 'rejected_by', 'rejected_at', 'rejection_reason', 'forecast_run_id', 'forecast_rule_version', 'forecast_source', 'forecast_fallback_reason', 'forecast_conversion_snapshot_json'])]
class OrderRecommendation extends Model
{
    public function items(): HasMany
    {
        return $this->hasMany(OrderRecommendationItem::class);
    }

    public function purchases(): BelongsToMany
    {
        return $this->belongsToMany(Purchase::class, 'order_recommendation_purchases');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    protected function casts(): array
    {
        return [
            'business_date' => 'date', 'observed_at' => 'datetime',
            'status' => OrderRecommendationStatus::class,
            'approved_at' => 'datetime', 'rejected_at' => 'datetime',
            'forecast_conversion_snapshot_json' => 'array',
        ];
    }
}
