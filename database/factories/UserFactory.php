<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\UserRole;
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
            'terms_accepted_at' => now(),
            'privacy_accepted_at' => now(),
            'consent_version' => config('legal.version'),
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
     * Give the user a finished profile that is hidden from discovery.
     */
    public function incognitoProfile(Gender $gender = Gender::Female): static
    {
        return $this->afterCreating(function (User $user) use ($gender): void {
            if ($user->profile()->doesntExist()) {
                Profile::factory()->for($user)->incognito()->forGender($gender)->create();
            }
        });
    }

    /**
     * Indicate that the member still has to accept the current legal terms.
     */
    public function unconsented(): static
    {
        return $this->state(fn (array $attributes) => [
            'terms_accepted_at' => null,
            'privacy_accepted_at' => null,
            'consent_version' => null,
        ]);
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
        $domain = str($email)->after('@')->lower()->value();

        return $this->state(fn (array $attributes) => [
            'school_email' => null,
            'school_verified_at' => null,
            'campus_email_domain' => $domain,
            'campus_institution' => 'University of Lagos',
            'campus_email_hash' => hash('sha256', fake()->unique()->uuid()),
            'campus_verified_at' => now(),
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
