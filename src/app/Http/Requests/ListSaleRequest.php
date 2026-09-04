<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['status' => ['sometimes', 'in:DRAFT,CONFIRMED'], 'sold_at_from' => ['sometimes', 'date'], 'sold_at_to' => ['sometimes', 'date'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']];
    }
}
