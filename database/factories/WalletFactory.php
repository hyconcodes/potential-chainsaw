<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wallet>
 */
class WalletFactory extends Factory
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
            'slug' => null,
            'purchased_balance' => 0,
            'earned_balance' => 0,
        ];
    }

    /**
     * Indicate that this is the platform's system wallet.
     */
    public function platform(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => null,
            'slug' => Wallet::PLATFORM_SLUG,
        ]);
    }

    /**
     * Start the wallet with the given bucket balances.
     */
    public function withBalances(int $purchased = 0, int $earned = 0): static
    {
        return $this->state(fn (array $attributes) => [
            'purchased_balance' => $purchased,
            'earned_balance' => $earned,
        ]);
    }
}
