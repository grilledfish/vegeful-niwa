<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\PointTransactionType;
use App\Exceptions\SaleStateException;
use App\Models\CustomerOrder;
use App\Models\PointRule;
use App\Models\PointTransaction;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PointService
{
    public function balance(User $user): int
    {
        $baseline = DB::table('point_balance_baselines')->where('user_id', $user->id)->first();
        if (! $baseline) {
            return (int) PointTransaction::query()->where('user_id', $user->id)->sum('points');
        }

        return (int) $baseline->points + (int) PointTransaction::query()->where('user_id', $user->id)->where('created_at', '>', $baseline->cutover_at)->sum('points');
    }

    public function awardForSale(Sale $sale, $items): ?PointTransaction
    {
        if (! $sale->customer_user_id) {
            return null;
        }
        $rule = PointRule::query()->where('rule_code', 'SMOOTHIE_PURCHASE')->where('status', 'ACTIVE')->first();
        if (! $rule) {
            return null;
        }
        $units = 0;
        foreach ($items as $item) {
            if ($item->product?->point_eligible && bccomp((string) $item->unit_price, '0.00', 2) > 0 && bccomp((string) $item->quantity, (string) ((int) $item->quantity), 3) === 0) {
                $units += (int) $item->quantity;
            }
        }
        if ($units < 1) {
            return null;
        }
        $points = $units * $rule->points;
        $tx = PointTransaction::query()->firstOrCreate(['user_id' => $sale->customer_user_id, 'type' => PointTransactionType::Earn, 'rule_code' => $rule->rule_code, 'reference_type' => 'Sale', 'reference_id' => $sale->id], ['sale_id' => $sale->id, 'points' => $points, 'description' => "スムージー{$units}杯購入", 'rule_version' => (string) $rule->id, 'metadata' => ['sale_id' => $sale->id, 'eligible_quantity' => number_format($units, 3, '.', ''), 'points_per_unit' => $rule->points, 'awarded_points' => $points]]);
        if ($tx->wasRecentlyCreated) {
            app(AuditLogService::class)->record(AuditAction::PointEarn, 'POINT_TRANSACTION', $tx->id, [], ['points' => $points], ['sale_id' => $sale->id], $sale->customer);
        }

        return $tx;
    }

    public function awardForCompletedOrder(CustomerOrder $order, User $actor): ?PointTransaction
    {
        $sale = $order->sale()->with(['customer', 'items.product'])->lockForUpdate()->firstOrFail();
        $transaction = $this->awardForSale($sale, $sale->items);
        if ($transaction) {
            app(AuditLogService::class)->record(AuditAction::PointEarn, 'CUSTOMER_ORDER', $order->id, [], ['point_transaction_id' => $transaction->id], ['completed_by' => $actor->id], $actor);
        }

        return $transaction;
    }

    public function reverseSaleEarning(Sale $sale, User $actor): void
    {
        if (! $sale->customer_user_id) {
            return;
        }
        $earn = PointTransaction::query()->where(['user_id' => $sale->customer_user_id, 'type' => PointTransactionType::Earn, 'rule_code' => 'SMOOTHIE_PURCHASE', 'reference_type' => 'Sale', 'reference_id' => $sale->id])->lockForUpdate()->first();
        if (! $earn || PointTransaction::query()->where('reversal_of_point_transaction_id', $earn->id)->exists()) {
            return;
        }
        if ($this->balance($sale->customer) < $earn->points) {
            throw new SaleStateException('購入ポイントを取り消す残高が不足しているため、販売取消できません。管理者対応が必要です。');
        }
        $tx = PointTransaction::query()->create(['user_id' => $earn->user_id, 'type' => PointTransactionType::Reversal, 'points' => -$earn->points, 'reference_type' => 'Sale', 'reference_id' => $sale->id, 'description' => '販売取消による購入ポイント取消', 'rule_code' => $earn->rule_code, 'rule_version' => $earn->rule_version, 'metadata' => ['sale_id' => $sale->id], 'reversal_of_point_transaction_id' => $earn->id]);
        app(AuditLogService::class)->record(AuditAction::PointReversal, 'POINT_TRANSACTION', $tx->id, [], ['points' => -$earn->points], ['reversal_of' => $earn->id], $actor);
    }

    public function spendReward(Reward $reward, User $user): RewardRedemption
    {
        return DB::transaction(function () use ($reward, $user): RewardRedemption {
            $reward = Reward::query()->lockForUpdate()->findOrFail($reward->id);
            if ($reward->status !== 'ACTIVE') {
                throw ValidationException::withMessages(['reward' => '交換できない特典です。']);
            }
            if ($this->balance($user) < $reward->required_points) {
                throw ValidationException::withMessages(['points' => 'ポイント残高が不足しています。']);
            }
            $redemption = RewardRedemption::query()->create(['user_id' => $user->id, 'reward_id' => $reward->id, 'required_points_snapshot' => $reward->required_points, 'status' => 'ISSUED', 'redeemed_at' => now()]);
            $tx = PointTransaction::query()->create(['user_id' => $user->id, 'type' => PointTransactionType::Spend, 'points' => -$reward->required_points, 'reference_type' => 'RewardRedemption', 'reference_id' => $redemption->id, 'description' => $reward->name, 'rule_code' => 'REWARD_REDEMPTION', 'metadata' => ['reward_id' => $reward->id, 'required_points_snapshot' => $reward->required_points]]);
            app(AuditLogService::class)->record(AuditAction::PointSpend, 'POINT_TRANSACTION', $tx->id, [], ['points' => -$reward->required_points], ['redemption_id' => $redemption->id], $user);

            return $redemption;
        });
    }
}
