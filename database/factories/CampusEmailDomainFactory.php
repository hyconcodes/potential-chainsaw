<?php

namespace Database\Factories;

use App\Models\CampusEmailDomain;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CampusEmailDomain>
 */
class CampusEmailDomainFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'domain' => fake()->unique()->domainName().'.edu.ng',
            'institution_name' => fake()->company().' University',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
