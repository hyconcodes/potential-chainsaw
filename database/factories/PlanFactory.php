<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'coins' => fake()->randomElement([300, 500, 1000, 2000, 5000, 10000]),
            'price_kobo' => fake()->numberBetween(25000, 1500000),
            'one_time_only' => false,
            'is_active' => true,
            'sort_order' => fake()->numberBetween(0, 20),
        ];
    }

    /**
     * Indicate that the plan is hidden from members.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the plan can only be bought once per member.
     */
    public function oneTime(): static
    {
        return $this->state(fn (array $attributes) => [
            'one_time_only' => true,
        ]);
    }
}
