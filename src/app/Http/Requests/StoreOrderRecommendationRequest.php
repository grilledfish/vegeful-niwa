<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRecommendationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'business_date' => ['required', 'date_format:Y-m-d'], 'observed_at' => ['required', 'date'],
            'forecast_run_id' => ['sometimes', 'nullable', 'integer', 'exists:demand_forecast_runs,id'],
            'weather_code' => ['required', 'string', 'max:30'], 'weather_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_setting_id' => ['required', 'integer', 'distinct', 'exists:supplier_ingredient_order_settings,id'],
            'items.*.observed_stock_quantity' => ['required', 'decimal:0,3', 'min:0'],
            'items.*.daily_forecast_quantity' => ['required', 'decimal:0,3', 'min:0'],
            'items.*.coverage_days' => ['sometimes', 'decimal:0,3', 'gt:0', 'max:30'],
            'items.*.estimated_unit_price' => ['sometimes', 'decimal:0,4', 'min:0'],
        ];
    }
}
