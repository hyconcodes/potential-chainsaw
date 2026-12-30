<?php

namespace Database\Seeders;

use App\Models\CrushType;
use Illuminate\Database\Seeder;

class CrushTypesSeeder extends Seeder
{
    /**
     * Seed placeholder Crush types. Prices and shares are editable in admin.
     */
    public function run(): void
    {
        if (CrushType::query()->exists()) {
            return;
        }

        $types = [
            [
                'name' => 'Spark',
                'emoji' => '✨',
                'price_coins' => 10,
                'recipient_coins' => 7,
                'decline_placeholder' => 'Not feeling it, but thanks',
                'decline_suggestions' => ['Not my type', 'Just here for friends', 'Not looking right now'],
            ],
            [
                'name' => 'Rose',
                'emoji' => '🌹',
                'price_coins' => 30,
                'recipient_coins' => 24,
                'decline_placeholder' => "You're not my type",
                'decline_suggestions' => ['Not my type', "We're not a match", 'Seeing someone'],
            ],
            [
                'name' => 'Heart',
                'emoji' => '💖',
                'price_coins' => 60,
                'recipient_coins' => 48,
                'decline_placeholder' => "You're sweet, but not for me",
                'decline_suggestions' => ['Not my type', 'Too far away', 'Not looking right now'],
            ],
            [
                'name' => 'Crown',
                'emoji' => '👑',
                'price_coins' => 150,
                'recipient_coins' => 120,
                'decline_placeholder' => "I'm flattered, but I'll pass",
                'decline_suggestions' => ['Not my type', 'Seeing someone', 'Not ready to date'],
            ],
        ];

        foreach ($types as $index => $type) {
            CrushType::create([
                ...$type,
                'is_active' => true,
                'sort_order' => $index + 1,
            ]);
        }
    }
}
