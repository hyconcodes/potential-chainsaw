<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlansSeeder extends Seeder
{
    /**
     * Seed the placeholder coin plans from the product spec.
     */
    public function run(): void
    {
        if (Plan::query()->exists()) {
            return;
        }

        $plans = [
            ['name' => 'Starter', 'coins' => 300, 'price_kobo' => 25000, 'one_time_only' => true],
            ['name' => 'Basic', 'coins' => 500, 'price_kobo' => 68000, 'one_time_only' => false],
            ['name' => 'Plus', 'coins' => 1000, 'price_kobo' => 125000, 'one_time_only' => false],
            ['name' => 'Pro', 'coins' => 2000, 'price_kobo' => 274500, 'one_time_only' => false],
            ['name' => 'Elite', 'coins' => 5000, 'price_kobo' => 685000, 'one_time_only' => false],
            ['name' => 'Max', 'coins' => 10000, 'price_kobo' => 1460000, 'one_time_only' => false],
        ];

        foreach ($plans as $index => $plan) {
            Plan::create([
                ...$plan,
                'is_active' => true,
                'sort_order' => $index + 1,
            ]);
        }
    }
}
