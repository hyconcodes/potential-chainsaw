<?php

namespace Database\Factories;

use App\Enums\WithdrawalStatus;
use App\Models\BankAccount;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Withdrawal>
 */
class WithdrawalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $coins = fake()->numberBetween(200, 5000);

        return [
            'user_id' => User::factory(),
            'bank_account_id' => BankAccount::factory(),
            'reference' => 'wd_'.Str::uuid()->toString(),
            'coins' => $coins,
            'fee_coins' => 0,
            'net_coins' => $coins,
            'amount_kobo' => $coins * 100,
            'status' => WithdrawalStatus::Pending,
            'attempts' => 0,
            'gateway_reference' => null,
            'gateway_payload' => null,
            'failure_reason' => null,
            'processed_at' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => WithdrawalStatus::Paid,
            'gateway_reference' => 'pay_fake_'.fake()->unique()->numerify('######'),
            'processed_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => WithdrawalStatus::Failed,
            'failure_reason' => 'The bank rejected the payout.',
        ]);
    }
}
