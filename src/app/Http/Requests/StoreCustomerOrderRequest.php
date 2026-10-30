<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'pickup_slot_id' => ['required', 'integer', 'exists:pickup_slots,id'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.offering_id' => ['required_without:items.*.product_id', 'integer', 'distinct', 'exists:product_recipe_offerings,id'],
            'items.*.product_id' => ['required_without:items.*.offering_id', 'integer', 'distinct', 'exists:products,id'],
            'items.*.recipe_version_id' => ['required_without:items.*.offering_id', 'integer', 'exists:recipe_versions,id'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:99999999999.999'],
        ];
    }
}
