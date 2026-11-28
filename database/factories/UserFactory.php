<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\UserRole;
use App\Models\Avatar;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => Str::lower(fake()->unique()->userName()),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => UserRole::User,
            'last_active_at' => now()->subMinutes(fake()->numberBetween(0, 720)),
        ];
    }

    /**
     * Indicate that the user is an administrator.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
            'username' => 'admin'.fake()->unique()->numerify('####'),
        ]);
    }

    /**
     * Give the user a finished profile so app screens treat them as onboarded.
     */
    public function onboarded(): static
    {
        return $this->afterCreating(function (User $user): void {
            if ($user->profile()->doesntExist()) {
                Profile::factory()->for($user)->create();
            }
        });
    }

    /**
     * Give the user a finished private profile with a chosen avatar.
     */
    public function privateProfile(Gender $gender = Gender::Female): static
    {
        return $this->afterCreating(function (User $user) use ($gender): void {
            if ($user->profile()->doesntExist()) {
                Profile::factory()->for($user)->private()->forGender($gender)->create([
                    'avatar_id' => Avatar::factory()->forGender($gender),
                ]);
            }
        });
    }

    /**
     * Indicate that the user has bought at least one coin plan.
     */
    public function subscribed(): static
    {
        return $this->state(fn (array $attributes) => [
            'has_subscribed_at' => now(),
        ]);
    }

    /**
     * Give the user a four-digit PIN. The model hashes it on assignment.
     */
    public function withPin(string $pin = '1234'): static
    {
        return $this->state(fn (array $attributes) => [
            'pin_hash' => $pin,
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ]);
    }

    /**
     * Indicate that the user's school email has been verified.
     */
    public function schoolVerified(string $email = 'student@unilag.edu.ng'): static
    {
        return $this->state(fn (array $attributes) => [
            'school_email' => $email,
            'school_verified_at' => now(),
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function warned(): static
    {
        return $this->state(fn (array $attributes) => [
            'warned_at' => now(),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'suspended_at' => now(),
        ]);
    }

    public function banned(): static
    {
        return $this->state(fn (array $attributes) => [
            'banned_at' => now(),
        ]);
    }
}
