<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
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
            'body' => fake()->paragraph(),
            'quoted_post_id' => null,
            'is_anonymous' => false,
            'anon_name' => null,
        ];
    }

    public function anonymous(?string $name = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_anonymous' => true,
            'anon_name' => $name ?? 'User_'.strtolower(fake()->bothify('??####')),
        ]);
    }

    public function quote(Post $original): static
    {
        return $this->state(fn (array $attributes): array => [
            'quoted_post_id' => $original->getKey(),
        ]);
    }

    public function by(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => $user->getKey(),
        ]);
    }
}
