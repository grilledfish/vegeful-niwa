<?php

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Enums\PointTransactionType;
use App\Enums\RewardRedemptionStatus;
use App\Http\Controllers\Controller;
use App\Models\PointTransaction;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Services\AuditLogService;
use App\Services\PointService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RewardController extends Controller
{
    public function __construct(private readonly PointService $points) {}

    public function index()
    {
        return ['data' => Reward::query()->where('status', 'ACTIVE')->get()];
    }

    public function redeem(Request $request, Reward $reward)
    {
        return ['data' => $this->points->spendReward($reward, $request->user())];
    }

    public function mine(Request $request)
    {
        return ['data' => RewardRedemption::query()->with('reward')->where('user_id', $request->user()->id)->latest()->paginate(50)];
    }

    public function markUsed(Request $request, RewardRedemption $redemption)
    {
        if (! $request->user()->hasAnyRole(['ADMIN', 'OWNER', 'INPUT'])) {
            abort(403);
        }

        return DB::transaction(function () use ($redemption, $request) {
            $r = RewardRedemption::query()->lockForUpdate()->findOrFail($redemption->id);
            if ($r->status !== RewardRedemptionStatus::Issued) {
                throw ValidationException::withMessages(['redemption' => '未使用の特典だけ利用できます。']);
            } $r->update(['status' => RewardRedemptionStatus::Used, 'used_at' => now()]);
            app(AuditLogService::class)->record(AuditAction::RewardUse, 'REWARD_REDEMPTION', $r->id, ['status' => 'ISSUED'], ['status' => 'USED'], [], $request->user());

            return ['data' => $r->refresh()];
        });
    }

    public function cancel(Request $request, RewardRedemption $redemption)
    {
        if (! $request->user()->hasAnyRole(['ADMIN', 'OWNER'])) {
            abort(403);
        }

        return DB::transaction(function () use ($redemption, $request) {
            $r = RewardRedemption::query()->lockForUpdate()->findOrFail($redemption->id);
            if ($r->status !== RewardRedemptionStatus::Issued) {
                throw ValidationException::withMessages(['redemption' => '未使用の特典だけ取消できます。']);
            } $spend = PointTransaction::query()->where(['user_id' => $r->user_id, 'type' => PointTransactionType::Spend, 'reference_type' => 'RewardRedemption', 'reference_id' => $r->id])->lockForUpdate()->firstOrFail();
            $reverse = PointTransaction::query()->create(['user_id' => $r->user_id, 'type' => PointTransactionType::Reversal, 'points' => -$spend->points, 'reference_type' => 'RewardRedemption', 'reference_id' => $r->id, 'description' => '未使用特典取消によるポイント返還', 'rule_code' => 'REWARD_REDEMPTION', 'reversal_of_point_transaction_id' => $spend->id]);
            $r->update(['status' => RewardRedemptionStatus::Cancelled, 'cancelled_at' => now()]);
            app(AuditLogService::class)->record(AuditAction::RewardCancel, 'REWARD_REDEMPTION', $r->id, ['status' => 'ISSUED'], ['status' => 'CANCELLED'], ['reversal_id' => $reverse->id], $request->user());

            return ['data' => $r->refresh()];
        });
    }
}
