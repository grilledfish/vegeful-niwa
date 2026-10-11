<?php

namespace App\Http\Controllers\Api;

use App\Enums\CustomerOrderStatus;
use App\Enums\InventoryDocumentStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReceiptStatus;
use App\Enums\SaleStatus;
use App\Http\Controllers\Controller;
use App\Models\CustomerOrder;
use App\Models\InventoryCount;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\Waste;
use App\Services\InventoryDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileOperationsController extends Controller
{
    public function __construct(private readonly InventoryDashboardService $inventory) {}

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'REVIEWER']), 403);
        $inventory = $this->inventory->getSummary();
        $orderCounts = CustomerOrder::query()->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status');

        return response()->json(['data' => [
            'kpis' => [
                'orders_waiting' => collect([CustomerOrderStatus::Paid, CustomerOrderStatus::Accepted, CustomerOrderStatus::Preparing, CustomerOrderStatus::Ready])->sum(fn ($status) => (int) ($orderCounts[$status->value] ?? 0)),
                'payment_issues' => Payment::query()->where('status', 'FAILED')->count(),
                'negative_inventory' => $inventory['negative_count'],
                'low_inventory' => $inventory['low_stock_count'],
            ],
            'queues' => [
                ['key' => 'purchases', 'label' => '買付未確定', 'count' => Purchase::query()->where('status', PurchaseStatus::Draft)->count()],
                ['key' => 'receipts', 'label' => '入荷未確定', 'count' => Receipt::query()->where('status', ReceiptStatus::Draft)->count()],
                ['key' => 'sales', 'label' => '販売未確定', 'count' => Sale::query()->where('status', SaleStatus::Draft)->count()],
                ['key' => 'inventory-operations', 'label' => '棚卸・廃棄未確定', 'count' => InventoryCount::query()->where('status', InventoryDocumentStatus::Draft)->count() + Waste::query()->where('status', InventoryDocumentStatus::Draft)->count()],
            ],
            'orders' => collect(CustomerOrderStatus::cases())->map(fn ($status) => ['status' => $status->value, 'count' => (int) ($orderCounts[$status->value] ?? 0)])->values(),
            'links' => [['key' => 'daily-operations', 'label' => '日次運用'], ['key' => 'inventory-dashboard', 'label' => '在庫警告'], ['key' => 'recipes', 'label' => 'レシピ'], ['key' => 'audit-logs', 'label' => '監査ログ']],
        ]]);
    }
}
