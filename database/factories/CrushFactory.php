<?php

namespace Database\Factories;

use App\Enums\CrushStatus;
use App\Models\Crush;
use App\Models\CrushType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Crush>
 */
class CrushFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sender_id' => User::factory(),
            'recipient_id' => User::factory(),
            'crush_type_id' => CrushType::factory(),
            'type_name' => 'Rose',
            'type_emoji' => '🌹',
            'price_coins' => 50,
            'recipient_coins' => 40,
            'decline_placeholder' => "You're not my type",
            'decline_suggestions' => ['Not looking right now', "We're not a match"],
            'status' => CrushStatus::Pending,
            'pending_key' => null,
            'decline_reason' => null,
            'accepted_at' => null,
            'declined_at' => null,
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CrushStatus::Accepted,
            'pending_key' => null,
            'accepted_at' => now(),
            'decline_reason' => null,
            'declined_at' => null,
        ]);
    }

    public function declined(string $reason = 'Not looking right now'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CrushStatus::Declined,
            'pending_key' => null,
            'decline_reason' => $reason,
            'accepted_at' => null,
            'declined_at' => now(),
        ]);
    }

    public function forPair(User $sender, User $recipient): static
    {
        return $this->state(fn (array $attributes) => [
            'sender_id' => $sender->getKey(),
            'recipient_id' => $recipient->getKey(),
            'pending_key' => Crush::pendingKeyForUsers((int) $sender->getKey(), (int) $recipient->getKey()),
        ]);
    }
}
