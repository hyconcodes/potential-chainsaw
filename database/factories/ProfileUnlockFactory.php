<?php

namespace Database\Factories;

use App\Models\ProfileUnlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProfileUnlock>
 */
class ProfileUnlockFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'viewer_id' => User::factory(),
            'owner_id' => User::factory(),
            'price' => 50,
            'admin_fee' => 10,
            'owner_share' => 40,
        ];
    }
}
