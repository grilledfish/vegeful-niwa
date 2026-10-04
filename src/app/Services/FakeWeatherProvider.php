<?php

namespace App\Services;

use App\Contracts\WeatherProvider;
use Carbon\CarbonImmutable;

class FakeWeatherProvider implements WeatherProvider
{
    public function forecast(int $storeId, CarbonImmutable $businessDate): array
    {
        return ['weather_code' => null, 'minimum_temperature_c' => null, 'maximum_temperature_c' => null, 'source' => 'FAKE'];
    }
}
