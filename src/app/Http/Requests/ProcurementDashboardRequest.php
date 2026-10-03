<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class ProcurementDashboardRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $today = CarbonImmutable::today('Asia/Tokyo');
        $this->merge(['from' => $this->input('from', $today->startOfMonth()->toDateString()), 'to' => $this->input('to', $today->toDateString())]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']];
    }
}
