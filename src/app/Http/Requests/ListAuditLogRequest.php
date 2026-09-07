<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ListAuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user_id' => ['sometimes', 'integer', 'exists:users,id'], 'action' => ['sometimes', 'in:CREATE,UPDATE,CONFIRM,CANCEL,ACTIVATE,DEACTIVATE,ADJUST,DELETE,LOGIN,LOGOUT'],
            'auditable_type' => ['sometimes', 'string', 'in:PRODUCT,INGREDIENT,SUPPLIER,PURCHASE,RECEIPT,INVENTORY_COUNT,WASTE,INVENTORY_ADJUSTMENT,RECIPE,RECIPE_VERSION,RECIPE_VERSION_ITEM,SALE,SALE_ITEM,USER'],
            'auditable_id' => ['sometimes', 'integer', 'min:1'], 'actor_login_id' => ['sometimes', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->filled('from') || ! $this->filled('to') || $validator->errors()->hasAny(['from', 'to'])) {
                return;
            }
            $from = CarbonImmutable::createFromFormat('Y-m-d', $this->string('from'), 'Asia/Tokyo');
            $to = CarbonImmutable::createFromFormat('Y-m-d', $this->string('to'), 'Asia/Tokyo');
            if ($from->diffInDays($to) > 365) {
                $validator->errors()->add('to', '検索期間は366日以内で指定してください。');
            }
        }];
    }
}
