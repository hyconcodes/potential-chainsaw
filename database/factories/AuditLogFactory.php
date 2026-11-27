<?php

namespace Database\Factories;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'action' => fake()->randomElement(['settings.updated', 'plan.created', 'avatar.uploaded']),
            'subject_type' => null,
            'subject_id' => null,
            'meta' => null,
            'ip_address' => fake()->ipv4(),
        ];
    }

    /**
     * Indicate the action that was recorded.
     */
    public function action(string $action): static
    {
        return $this->state(fn (array $attributes) => [
            'action' => $action,
        ]);
    }
}
