<?php

namespace Database\Seeders;

use App\Models\PointRule;
use App\Models\Reward;
use Illuminate\Database\Seeder;

class PointRewardSeeder extends Seeder
{
    public function run(): void
    {
        PointRule::query()->updateOrCreate(['rule_code' => 'SMOOTHIE_PURCHASE'], ['name' => 'スムージー1杯購入', 'points' => 10, 'status' => 'ACTIVE']);
        Reward::query()->updateOrCreate(['reward_code' => 'SMOOTHIE_FREE'], ['name' => 'スムージー1杯無料', 'description' => '店舗でスムージー1杯と交換', 'required_points' => 100, 'reward_type' => 'SMOOTHIE_FREE', 'status' => 'ACTIVE']);
    }
}
