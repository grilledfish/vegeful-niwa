<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['store_id', 'target_date', 'rule_id', 'rule_version', 'reference_from', 'reference_to', 'frozen_at', 'executed_by', 'factor_snapshot_json'])]
class DemandForecastRun extends Model
{
    public function items(): HasMany
    {
        return $this->hasMany(DemandForecastItem::class, 'run_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(DemandForecastRule::class, 'rule_id');
    }

    protected function casts(): array
    {
        return ['target_date' => 'date:Y-m-d', 'reference_from' => 'date:Y-m-d', 'reference_to' => 'date:Y-m-d', 'frozen_at' => 'datetime', 'factor_snapshot_json' => 'array'];
    }
}
