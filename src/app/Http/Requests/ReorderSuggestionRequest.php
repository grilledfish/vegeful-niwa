<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReorderSuggestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'needs_order' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', 'in:CRITICAL,HIGH,MEDIUM,NONE'],
            'supplier_id' => ['sometimes', 'integer', 'exists:suppliers,id'],
            'search' => ['sometimes', 'string', 'max:120'],
            'sort' => ['sometimes', 'in:priority,name,supplier,recommended_order_quantity,estimated_order_amount,available_stock'],
            'direction' => ['sometimes', 'in:asc,desc'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'buy_cycle_days' => ['sometimes', 'integer', 'min:1', 'max:30'],
        ];
    }
}
