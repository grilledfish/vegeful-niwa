<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PurchaseAnalysisRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $today = CarbonImmutable::today('Asia/Tokyo');
        $this->merge([
            'from' => $this->input('from', $today->startOfMonth()->toDateString()),
            'to' => $this->input('to', $today->toDateString()),
        ]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['from', 'to'])) {
                return;
            }
            $from = CarbonImmutable::createFromFormat('Y-m-d', $this->validated('from'), 'Asia/Tokyo');
            $to = CarbonImmutable::createFromFormat('Y-m-d', $this->validated('to'), 'Asia/Tokyo');
            if ($from->diffInDays($to) > 365) {
                $validator->errors()->add('to', '集計期間は366日以内で指定してください。');
            }
        }];
    }
}
