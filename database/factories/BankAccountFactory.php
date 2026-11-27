<?php

namespace Database\Factories;

use App\Models\BankAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankAccount>
 */
class BankAccountFactory extends Factory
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
            'bank_code' => '058',
            'bank_name' => 'Guaranty Trust Bank',
            'account_number' => fake()->numerify('##########'),
            'account_name' => strtoupper(fake()->name()),
            'currency' => 'NGN',
            'destination_id' => 'pd_fake_'.fake()->unique()->numerify('######'),
            'destination_status' => 'approved',
            'is_usable' => true,
            'last_resolved_at' => now(),
        ];
    }

    /**
     * Indicate that the account has been resolved but the payout destination
     * is still waiting for the gateway's review.
     */
    public function pendingReview(): static
    {
        return $this->state(fn (array $attributes) => [
            'destination_status' => 'pending_review',
            'is_usable' => false,
        ]);
    }
}
