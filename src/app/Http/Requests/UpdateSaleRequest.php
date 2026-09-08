<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['sold_at' => ['sometimes', 'required', 'date'], 'note' => ['sometimes', 'nullable', 'string', 'max:2000'], 'negative_stock_reason' => ['sometimes', 'nullable', 'string', 'max:1000'], 'status' => ['prohibited'], 'confirmed_at' => ['prohibited'], 'confirmed_by' => ['prohibited']];
    }
}
