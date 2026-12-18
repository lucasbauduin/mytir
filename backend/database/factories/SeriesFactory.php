<?php

namespace Database\Factories;

use App\Models\CompetitionDiscipline;
use App\Models\Series;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Series> */
class SeriesFactory extends Factory
{
    protected $model = Series::class;

    public function definition(): array
    {
        return [
            'competition_discipline_id' => CompetitionDiscipline::factory(),
            'date' => '2100-10-10',
            'start_time' => '09:00',
            'end_time' => '10:00',
            'capacity' => 10,
            'is_cancelled' => false,
            'created_by' => User::factory()->manager(),
        ];
    }

    public function cancelled(): static
    {
        return $this->state(['is_cancelled' => true]);
    }
}
