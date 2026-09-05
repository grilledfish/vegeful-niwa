<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'sort' => ['sometimes', 'in:sales_amount,total_cost,gross_profit,quantity,sale_count'],
            'direction' => ['sometimes', 'in:asc,desc'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['from', 'to'])) {
                return;
            }
            $from = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->input('from'), 'Asia/Tokyo');
            $to = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->input('to'), 'Asia/Tokyo');
            if ($from->diffInDays($to) > 365) {
                $validator->errors()->add('to', '集計期間は366日以内で指定してください。');
            }
        }];
    }
}
