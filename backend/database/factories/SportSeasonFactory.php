<?php

namespace Database\Factories;

use App\Models\SportSeason;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SportSeason> */
class SportSeasonFactory extends Factory
{
    protected $model = SportSeason::class;

    public function definition(): array
    {
        $year = fake()->unique()->numberBetween(2100, 2400);

        return [
            'name' => "Saison {$year}",
            'start_date' => "{$year}-09-01",
            'end_date' => ($year + 1).'-08-31',
            'is_active' => true,
        ];
    }

    public function between(string $start, string $end): static
    {
        return $this->state(['start_date' => $start, 'end_date' => $end]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
