<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DailyOperationsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
