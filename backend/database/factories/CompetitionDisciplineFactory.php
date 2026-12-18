<?php

namespace Database\Factories;

use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompetitionDiscipline> */
class CompetitionDisciplineFactory extends Factory
{
    protected $model = CompetitionDiscipline::class;

    public function definition(): array
    {
        return [
            'competition_id' => Competition::factory(),
            'discipline_id' => Discipline::factory(),
        ];
    }
}
