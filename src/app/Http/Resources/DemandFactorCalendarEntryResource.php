<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DemandFactorCalendarEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'business_date' => $this->business_date?->format('Y-m-d'),
            'weekday' => $this->weekday,
            'record_type' => $this->record_type,
            'weather_code' => $this->weather_code,
            'minimum_temperature_c' => $this->minimum_temperature_c,
            'maximum_temperature_c' => $this->maximum_temperature_c,
            'season_code' => $this->season_code,
            'event_code' => $this->event_code,
            'event_note' => $this->event_note,
            'promotion_flag' => $this->promotion_flag,
            'source' => $this->source,
            'updated_at' => $this->updated_at,
        ];
    }
}
