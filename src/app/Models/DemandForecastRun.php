<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['store_id', 'target_date', 'rule_id', 'status', 'started_at', 'completed_at', 'executed_by', 'factor_snapshot', 'message'])]
class DemandForecastRun extends Model
{
    public function items(): HasMany
    {
        return $this->hasMany(DemandForecastItem::class, 'run_id');
    }

    protected function casts(): array
    {
        return ['target_date' => 'date', 'started_at' => 'datetime', 'completed_at' => 'datetime', 'factor_snapshot' => 'array'];
    }
}
