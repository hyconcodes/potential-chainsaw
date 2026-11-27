<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\ProfileVisibility;
use App\Models\Profile;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gender = fake()->randomElement(Gender::cases());

        return [
            'user_id' => User::factory(),
            'school_id' => School::factory(),
            'avatar_id' => null,
            'visibility' => ProfileVisibility::Public,
            'gender' => $gender,
            'interested_in' => $gender === Gender::Male ? Gender::Female : Gender::Male,
            'date_of_birth' => now()->subYears(fake()->numberBetween(19, 29))->subDays(fake()->numberBetween(0, 360))->toDateString(),
            'bio' => fake()->sentence(12),
            'department' => fake()->randomElement(['Computer Science', 'Law', 'Medicine', 'Economics', 'Mass Communication']),
            'level' => fake()->randomElement(['100', '200', '300', '400', '500']),
            'work' => 'Student',
            'lat' => 6.5244,
            'lng' => 3.3792,
            'city' => fake()->randomElement(['Yaba', 'Akoka', 'Ikeja', 'Surulere']),
            'state' => 'Lagos',
            'details' => [
                'relationship_goal' => 'Long-term',
                'height_cm' => fake()->numberBetween(155, 195),
                'religion' => null,
                'smoking' => 'Never',
                'drinking' => 'Socially',
                'interests' => ['Music', 'Food'],
                'traits' => ['Funny', 'Calm'],
                'languages' => ['English', 'Pidgin'],
            ],
            'onboarded_at' => now(),
        ];
    }

    public function private(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => ProfileVisibility::Private,
        ]);
    }

    public function public(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => ProfileVisibility::Public,
        ]);
    }

    /**
     * A profile that has not finished onboarding yet.
     */
    public function incomplete(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => null,
            'interested_in' => null,
            'bio' => null,
            'school_id' => null,
            'department' => null,
            'level' => null,
            'city' => null,
            'state' => null,
            'lat' => null,
            'lng' => null,
            'details' => null,
            'onboarded_at' => null,
        ]);
    }

    public function forGender(Gender $gender): static
    {
        return $this->state(fn (array $attributes) => [
            'gender' => $gender,
            'interested_in' => $gender === Gender::Male ? Gender::Female : Gender::Male,
        ]);
    }

    public function interestedIn(Gender $gender): static
    {
        return $this->state(fn (array $attributes) => [
            'interested_in' => $gender,
        ]);
    }
}
