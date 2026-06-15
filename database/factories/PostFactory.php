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
            'title' => fake()->sentence(5),
            'content' => fake()->paragraphs(3, true),
            'risk_score' => fake()->numberBetween(20, 80),
            'risk_level' => fake()->randomElement(['low', 'medium', 'high']),
        ];
    }
}
