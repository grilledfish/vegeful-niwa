<?php

namespace App\Services;

use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReorderPurchaseService
{
    public function __construct(
        private readonly ReorderSuggestionService $suggestions,
        private readonly PurchaseService $purchases,
    ) {}

    public function createDraftPurchases(array $input, User $user): Collection
    {
        $items = $this->validateSelections($input['items']);
        $purchaseDate = $input['purchase_date'] ?? now()->toDateString();

        return DB::transaction(function () use ($items, $input, $user, $purchaseDate): Collection {
            return collect($items)->groupBy('supplier_id')->map(function (Collection $supplierItems, int|string $supplierId) use ($input, $purchaseDate, $user): Purchase {
                return $this->purchases->create([
                    'supplier_id' => (int) $supplierId,
                    'purchase_date' => $purchaseDate,
                    'expected_date' => $input['expected_date'] ?? null,
                    'remarks' => $input['remarks'] ?? null,
                    'items' => $supplierItems->map(fn (array $item): array => [
                        'ingredient_id' => $item['ingredient_id'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                    ])->values()->all(),
                ], $user);
            })->values();
        });
    }

    public function validateSelections(array $selections): array
    {
        $suggestions = collect($this->suggestions->getSuggestions(['limit' => 100000]))->keyBy('ingredient_id');
        $validated = [];

        foreach ($selections as $selection) {
            $suggestion = $suggestions->get((int) $selection['ingredient_id']);
            if ($suggestion === null) {
                throw ValidationException::withMessages(['items' => '選択された原材料の発注提案を再計算できません。']);
            }
            if ($suggestion['supplier'] === null) {
                throw ValidationException::withMessages(['items' => "{$suggestion['ingredient_name']}は仕入先未設定のため発注下書きを作成できません。"]);
            }
            if (! $suggestion['needs_order'] || bccomp($suggestion['recommended_order_quantity'], '0.000', 3) <= 0) {
                throw ValidationException::withMessages(['items' => "{$suggestion['ingredient_name']}は現在発注不要です。最新の提案を確認してください。"]);
            }

            $supplier = Supplier::query()->whereKey($suggestion['supplier']['id'])->where('active', true)->first();
            if ($supplier === null) {
                throw ValidationException::withMessages(['items' => "{$suggestion['ingredient_name']}の仕入先が利用できません。"]);
            }

            $validated[] = [
                'ingredient_id' => (int) $suggestion['ingredient_id'],
                'supplier_id' => $supplier->id,
                'quantity' => $selection['quantity'],
                'unit_price' => $selection['unit_price'] ?? $suggestion['estimated_unit_cost'],
            ];
        }

        return $validated;
    }
}
