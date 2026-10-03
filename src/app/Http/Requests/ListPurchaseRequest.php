<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListPurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'purchase_no' => ['sometimes', 'string', 'max:30'], 'supplier' => ['sometimes', 'string', 'max:160'],
            'status' => ['sometimes', 'in:DRAFT,ORDERED,PARTIAL,RECEIVED,CANCELLED'],
            'source_type' => ['sometimes', 'in:FAX_ORDER,DIRECT_PURCHASE'],
            'purchase_date_from' => ['sometimes', 'date_format:Y-m-d'], 'purchase_date_to' => ['sometimes', 'date_format:Y-m-d'],
            'expected_date_from' => ['sometimes', 'date_format:Y-m-d'], 'expected_date_to' => ['sometimes', 'date_format:Y-m-d'],
            'sort' => ['sometimes', 'in:purchase_no,purchase_date,expected_date,status,total_amount,created_at'],
            'direction' => ['sometimes', 'in:asc,desc'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
