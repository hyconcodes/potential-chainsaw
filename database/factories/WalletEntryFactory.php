<?php

namespace Database\Factories;

use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Models\Wallet;
use App\Models\WalletEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WalletEntry>
 */
class WalletEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'wallet_id' => Wallet::factory(),
            'bucket' => fake()->randomElement(WalletBucket::cases()),
            'amount' => fake()->numberBetween(1, 500),
            'type' => WalletEntryType::Adjustment,
            'counterparty_wallet_id' => null,
            'reference_type' => null,
            'reference_id' => null,
            'idempotency_key' => fake()->unique()->uuid(),
            'balances_after' => [
                'purchased' => 0,
                'earned' => 0,
            ],
            'meta' => null,
        ];
    }
}
