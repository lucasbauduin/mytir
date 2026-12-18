<?php

namespace Database\Factories;

use App\Models\ShootingRange;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShootingRange> */
class ShootingRangeFactory extends Factory
{
    protected $model = ShootingRange::class;

    public function definition(): array
    {
        return [
            'name' => 'Stand '.fake()->unique()->numerify('######'),
            'address' => fake()->streetAddress(),
            'postal_code' => fake()->numerify('#####'),
            'city' => fake()->city(),
            'additional_info' => fake()->optional()->sentence(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
