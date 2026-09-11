<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['sold_at' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:2000'], 'negative_stock_reason' => ['nullable', 'string', 'max:1000'], 'customer_user_id' => ['nullable', 'integer', 'exists:users,id'], 'status' => ['prohibited'], 'created_by' => ['prohibited'], 'confirmed_at' => ['prohibited'], 'confirmed_by' => ['prohibited']];
    }
}
