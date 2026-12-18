<?php

namespace Database\Factories;

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Competition> */
class CompetitionFactory extends Factory
{
    protected $model = Competition::class;

    public function definition(): array
    {
        return [
            'name' => 'Compétition '.fake()->unique()->numerify('######'),
            'description' => fake()->optional()->sentence(),
            'shooting_range_id' => ShootingRange::factory(),
            'sport_season_id' => SportSeason::factory(),
            'start_date' => '2100-10-10',
            'end_date' => '2100-10-11',
            'status' => CompetitionStatus::Draft,
            'archived_at' => null,
            'created_by' => User::factory()->manager(),
        ];
    }

    public function status(CompetitionStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    public function archived(): static
    {
        return $this->state(['status' => CompetitionStatus::Finished, 'archived_at' => now()]);
    }
}
