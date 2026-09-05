<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InventoryDashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'in:NEGATIVE,OUT_OF_STOCK,LOW_STOCK,OK'],
            'search' => ['sometimes', 'string', 'max:120'],
            'sort' => ['sometimes', 'in:status,name,current_stock,inventory_value,usage_7_days,usage_30_days'],
            'direction' => ['sometimes', 'in:asc,desc'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
