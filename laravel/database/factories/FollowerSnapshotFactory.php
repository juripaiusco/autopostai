<?php

namespace Database\Factories;

use App\Models\FollowerSnapshot;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FollowerSnapshot>
 */
class FollowerSnapshotFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'channel' => 'facebook',
            'date' => now()->toDateString(),
            'followers' => fake()->numberBetween(100, 10000),
        ];
    }
}
