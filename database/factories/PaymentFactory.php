<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'plan_id' => Plan::factory(),
            'reference' => 'barnee_'.fake()->unique()->uuid(),
            'gateway' => 'bachs',
            'gateway_reference' => null,
            'amount_kobo' => 25000,
            'coins' => 300,
            'status' => PaymentStatus::Pending,
            'gateway_payload' => null,
            'paid_at' => null,
        ];
    }

    /**
     * Indicate that the payment completed successfully.
     */
    public function succeeded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Succeeded,
            'paid_at' => now(),
        ]);
    }

    /**
     * Indicate that the payment failed or expired.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Failed,
        ]);
    }
}
