<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['receipt_no' => ['sometimes', 'string', 'max:30'], 'purchase_no' => ['sometimes', 'string', 'max:30'], 'status' => ['sometimes', 'in:DRAFT,CONFIRMED,CANCELLED'], 'business_date_from' => ['sometimes', 'date_format:Y-m-d'], 'business_date_to' => ['sometimes', 'date_format:Y-m-d'], 'sort' => ['sometimes', 'in:receipt_no,received_at,business_date,status,created_at'], 'direction' => ['sometimes', 'in:asc,desc'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']];
    }
}
