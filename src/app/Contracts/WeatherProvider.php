<?php

namespace App\Contracts;

use Carbon\CarbonImmutable;

interface WeatherProvider
{
    /** @return array<string, mixed> */
    public function forecast(int $storeId, CarbonImmutable $businessDate): array;
}
