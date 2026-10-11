<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['job_type', 'store_id', 'target_date', 'status', 'started_at', 'finished_at', 'processed_count', 'success_count', 'failure_count', 'error_summary', 'result_json', 'executed_by'])]
class Phase03DailyJob extends Model
{
    protected function casts(): array
    {
        return ['target_date' => 'date:Y-m-d', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'result_json' => 'array'];
    }
}
