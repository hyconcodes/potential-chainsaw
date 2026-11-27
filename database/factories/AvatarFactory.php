<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\Avatar;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Avatar>
 */
class AvatarFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'disk' => 'public',
            'path' => 'avatars/'.fake()->uuid().'.png',
            'gender' => fake()->randomElement(Gender::cases()),
            'is_active' => true,
        ];
    }

    /**
     * Indicate the gender this avatar is meant for.
     */
    public function forGender(Gender $gender): static
    {
        return $this->state(fn (array $attributes) => [
            'gender' => $gender,
        ]);
    }
}
