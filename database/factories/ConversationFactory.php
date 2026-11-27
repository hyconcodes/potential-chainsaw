<?php

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_one_id' => User::factory(),
            'user_two_id' => User::factory(),
            'pair_key' => fake()->unique()->uuid(),
            'last_message_at' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Conversation $conversation): void {
            if ($conversation->user_one_id && $conversation->user_two_id) {
                $conversation->pair_key = Conversation::pairKeyForIds(
                    (int) $conversation->user_one_id,
                    (int) $conversation->user_two_id,
                );
            }
        });
    }

    /**
     * Open the conversation between two known members.
     */
    public function between(User $first, User $second): static
    {
        return $this->state(fn (array $attributes) => [
            'user_one_id' => $first->getKey(),
            'user_two_id' => $second->getKey(),
            'pair_key' => Conversation::pairKeyFor($first, $second),
        ]);
    }
}
