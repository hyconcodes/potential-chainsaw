<?php

namespace Database\Factories;

use App\Models\CrushType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CrushType>
 */
class CrushTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => Str::title(fake()->unique()->word()).' Crush',
            'emoji' => fake()->randomElement(['🌹', '💖', '✨', '👑']),
            'price_coins' => 50,
            'recipient_coins' => 40,
            'decline_placeholder' => "You're not my type",
            'decline_suggestions' => ['Not looking right now', "We're not a match"],
            'is_active' => true,
            'sort_order' => fake()->numberBetween(0, 20),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
