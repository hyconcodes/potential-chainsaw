<?php

namespace Database\Factories;

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Models\Media;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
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
            'type' => MediaType::Photo,
            'is_profile_picture' => false,
            'disk' => 'local',
            'path' => 'media/'.fake()->uuid().'.jpg',
            'original_name' => 'photo.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => fake()->numberBetween(50_000, 2_000_000),
            'status' => MediaStatus::Approved,
            'requires_review' => false,
            'sort_order' => 0,
        ];
    }

    public function video(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => MediaType::Video,
            'mime_type' => 'video/mp4',
            'original_name' => 'clip.mp4',
            'path' => 'media/'.fake()->uuid().'.mp4',
        ]);
    }

    public function profilePicture(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_profile_picture' => true,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => MediaStatus::Pending,
        ]);
    }

    public function requiresReview(): static
    {
        return $this->state(fn (array $attributes) => [
            'requires_review' => true,
        ]);
    }
}
