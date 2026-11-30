<?php

namespace Database\Factories;

use App\Models\PostInsight;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostInsight>
 */
class PostInsightFactory extends Factory
{
    public function definition(): array
    {
        $views = fake()->numberBetween(100, 5000);

        return [
            'channel' => 'facebook',
            'views' => $views,
            'reach' => intdiv($views * 7, 10),
            'reactions' => fake()->numberBetween(0, 200),
            'comments' => fake()->numberBetween(0, 30),
            'shares' => fake()->numberBetween(0, 20),
            'saves' => null,
            'clicks' => null,
            'fetched_at' => now(),
            'final' => false,
        ];
    }
}
