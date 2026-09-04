<?php

namespace App\Http\Requests;

use App\Models\PurchaseItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'purchase_id' => ['required', 'integer', Rule::exists('purchases', 'id')->whereIn('status', ['ORDERED', 'PARTIAL'])],
            'received_at' => ['required', 'date'], 'business_date' => ['required', 'date_format:Y-m-d'],
            'remarks' => ['nullable', 'string', 'max:2000'], 'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_item_id' => ['required', 'integer', 'distinct', 'exists:purchase_items,id'],
            'items.*.quantity' => ['required', 'decimal:0,3', 'gt:0'], 'items.*.unit_price' => ['required', 'decimal:0,4', 'min:0'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->filled('purchase_id') || ! is_array($this->input('items'))) {
                return;
            }
            $validIds = PurchaseItem::query()->where('purchase_id', $this->integer('purchase_id'))->pluck('id')->all();
            foreach ($this->input('items', []) as $index => $item) {
                if (isset($item['purchase_item_id']) && ! in_array((int) $item['purchase_item_id'], $validIds, true)) {
                    $validator->errors()->add("items.{$index}.purchase_item_id", '選択した発注明細は対象の発注に属していません。');
                }
            }
        }];
    }
}
