<?php

namespace App\Console\Commands;

use App\Enums\IdempotencyStatus;
use App\Models\IdempotencyKey;
use Illuminate\Console\Command;

class CleanupIdempotencyKeys extends Command
{
    protected $signature = 'idempotency:cleanup';

    protected $description = '完了済みで保存期間を過ぎたIdempotencyKeyを削除します。';

    public function handle(): int
    {
        $retentionDays = max(1, (int) config('idempotency.retention_days', 30));
        $threshold = now()->subDays($retentionDays);
        $deleted = IdempotencyKey::query()
            ->where('status', IdempotencyStatus::Completed)
            ->whereNotNull('completed_at')
            ->where('completed_at', '<', $threshold)
            ->delete();

        $this->info("{$deleted}件のIdempotencyKeyを削除しました。");

        return self::SUCCESS;
    }
}
