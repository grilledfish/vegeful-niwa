<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReorderPurchaseCreationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'created_purchase_count' => $this->resource['purchases']->count(),
            'purchases' => PurchaseResource::collection($this->resource['purchases']),
        ];
    }
}
