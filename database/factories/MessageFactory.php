<?php

namespace Database\Factories;

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'sender_id' => User::factory(),
            'type' => MessageType::Text,
            'body' => fake()->sentence(),
            'read_at' => null,
        ];
    }

    public function hi(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => MessageType::Hi,
            'body' => 'Hi',
        ]);
    }

    public function read(): static
    {
        return $this->state(fn (array $attributes) => [
            'read_at' => now(),
        ]);
    }

    public function from(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'sender_id' => $user->getKey(),
        ]);
    }
}
