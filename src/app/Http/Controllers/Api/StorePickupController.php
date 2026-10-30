<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PickupSlot;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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

    public function mobileSlots(Request $request): JsonResponse
    {
        $data = $request->validate(['store_id' => ['required', 'integer', 'exists:stores,id'], 'date' => ['required', 'date_format:Y-m-d']]);
        $store = Store::query()->whereKey($data['store_id'])->where('active', true)->firstOrFail();
        $from = Carbon::createFromFormat('Y-m-d', $data['date'], 'Asia/Tokyo')->startOfDay()->utc();
        $to = $from->copy()->addDay();
        $slots = PickupSlot::query()->whereBelongsTo($store)->where('active', true)->whereBetween('starts_at', [$from, $to])->where('starts_at', '>', now())->whereColumn('reserved_count', '<', 'capacity')->orderBy('starts_at')->get();

        return response()->json(['data' => $slots->map(fn ($slot) => ['id' => (string) $slot->id, 'store_id' => (string) $slot->store_id, 'starts_at' => $slot->starts_at->utc()->toISOString(), 'ends_at' => $slot->ends_at->utc()->toISOString(), 'remaining_capacity' => $slot->capacity - $slot->reserved_count])]);
    }
}
