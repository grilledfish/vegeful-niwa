<?php

namespace App\Services;

use App\Enums\OrderRecommendationStatus;
use App\Enums\PurchaseSourceType;
use App\Enums\PurchaseStatus;
use App\Models\OrderRecommendation;
use App\Models\Purchase;
use App\Models\PurchaseFaxDocument;
use Carbon\CarbonImmutable;

class ProcurementDashboardService
{
    public function summarize(string $from, string $to): array
    {
        $sources = collect(PurchaseSourceType::cases())->mapWithKeys(function (PurchaseSourceType $source) use ($from, $to): array {
            $query = Purchase::query()->where('source_type', $source)->whereIn('status', [PurchaseStatus::Ordered, PurchaseStatus::Partial, PurchaseStatus::Received])->whereDate('purchase_date', '>=', $from)->whereDate('purchase_date', '<=', $to);

            return [$source->value => ['source_type' => $source->value, 'count' => (clone $query)->count(), 'amount' => bcadd((string) (clone $query)->sum('total_amount'), '0', 2)]];
        });
        $totalAmount = $sources->reduce(fn (string $sum, array $row): string => bcadd($sum, $row['amount'], 2), '0.00');
        $sourceRows = $sources->map(function (array $row) use ($totalAmount): array {
            $row['amount_rate'] = bccomp($totalAmount, '0.00', 2) === 0 ? '0.00' : bcadd(bcmul(bcdiv($row['amount'], $totalAmount, 6), '100', 6), '0.005', 2);

            return $row;
        })->values()->all();

        return ['period' => compact('from', 'to'), 'sources' => $sourceRows, 'total_amount' => $totalAmount, 'alerts' => $this->alerts()];
    }

    private function alerts(): array
    {
        $today = CarbonImmutable::today('Asia/Tokyo');
        $tomorrow = $today->addDay()->toDateString();
        $rows = [];
        if (now('Asia/Tokyo')->hour >= 17 && ! OrderRecommendation::query()->whereDate('business_date', $tomorrow)->exists()) {
            $rows[] = ['type' => 'EVENING_STOCK_NOT_ENTERED', 'count' => 1, 'target_path' => '/order-recommendations'];
        }
        $proposed = OrderRecommendation::query()->where('status', OrderRecommendationStatus::Proposed)->count();
        if ($proposed > 0) {
            $rows[] = ['type' => 'RECOMMENDATION_PENDING_APPROVAL', 'count' => $proposed, 'target_path' => '/order-recommendations'];
        }
        $unsent = PurchaseFaxDocument::query()->where('status', 'GENERATED')->count();
        if ($unsent > 0) {
            $rows[] = ['type' => 'FAX_NOT_SENT', 'count' => $unsent, 'target_path' => '/purchase-fax-documents'];
        }
        $overdue = Purchase::query()->whereIn('status', [PurchaseStatus::Ordered, PurchaseStatus::Partial])->whereDate('expected_date', '<', $today->toDateString())->count();
        if ($overdue > 0) {
            $rows[] = ['type' => 'PURCHASE_OVERDUE', 'count' => $overdue, 'target_path' => '/purchases'];
        }
        $directOpen = Purchase::query()->where('source_type', PurchaseSourceType::DirectPurchase)->whereIn('status', [PurchaseStatus::Ordered, PurchaseStatus::Partial])->count();
        if ($directOpen > 0) {
            $rows[] = ['type' => 'DIRECT_PURCHASE_NOT_ACCOUNTED', 'count' => $directOpen, 'target_path' => '/direct-purchases'];
        }

        return $rows;
    }
}
