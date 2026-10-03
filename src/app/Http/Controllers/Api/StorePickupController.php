<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PickupSlot;
use App\Models\Store;
use Illuminate\Http\JsonResponse;

class StorePickupController extends Controller
{
    public function stores(): JsonResponse
    {
        return response()->json(['data' => Store::query()->where('active', true)->orderBy('id')->get(['id', 'code', 'name'])]);
    }

    public function slots(Store $store): JsonResponse
    {
        abort_unless($store->active, 404);
        $slots = PickupSlot::query()->whereBelongsTo($store)->where('active', true)->where('starts_at', '>', now())->whereColumn('reserved_count', '<', 'capacity')->orderBy('starts_at')->get();

        return response()->json(['data' => $slots->map(fn (PickupSlot $slot) => [
            'id' => $slot->id,
            'starts_at' => $slot->starts_at->toIso8601String(),
            'ends_at' => $slot->ends_at->toIso8601String(),
            'capacity' => $slot->capacity,
            'remaining_capacity' => $slot->capacity - $slot->reserved_count,
        ])]);
    }
}
